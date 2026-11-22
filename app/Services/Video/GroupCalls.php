<?php

namespace App\Services\Video;

use App\Models\Central\GroupCallUsage;
use App\Models\Central\Tenant;
use App\Models\ChatGroup;
use App\Models\GroupCall;
use App\Models\GroupCallUser;
use App\Models\User;
use App\Services\Alerts\Push;
use App\Services\Billing\ServicePrices;
use App\Services\Billing\Wallet;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Video calls of several people. Pictures and voices go through LiveKit; this class knows who may come in, who is in,
 * and what it costs:
 *   start()   a partner or a manager invites people        join()   gives the person a pass for the room
 *   seen()    every 20 seconds from each screen            leave()  the last but one leaves → the call ends
 *   Money: every person's started minutes (as LiveKit counts) × the price of group video, from the Admin's wallet.
 *   A call nobody else joined costs nothing.
 * Nothing is recorded.
 */
class GroupCalls
{
    /** A call nobody else joined is closed after this many minutes. */
    private const WAIT_MINUTES = 5;

    public function __construct(private LiveKit $liveKit, private Wallet $wallet, private Push $push) {}

    /** Null when a call may start, otherwise the reason it may not. */
    public function cannotStartReason(): ?string
    {
        $tenant = $this->tenant();

        return match (true) {
            ! $tenant->video_enabled => 'Video calls are not switched on for your account.',
            ! LiveKit::isReady() => 'Group video is not set up yet. Please contact Softnite.',
            LiveKit::limitReached() => 'The group video minutes of this month are used up. Please contact Softnite.',
            (float) $tenant->wallet_balance < 2 * $this->price() => // two people, one minute
                'The wallet balance is too low for a video call. Please add money.',
            default => null,
        };
    }

    /** @param Collection<int, User> $people already checked: the starter may call them */
    public function start(User $starter, string $title, Collection $people, ?ChatGroup $group = null): GroupCall
    {
        $call = GroupCall::create([
            'started_by' => $starter->id,
            'chat_group_id' => $group?->id,
            'title' => $title,
            'room' => tenant('id').'-'.Str::lower(Str::random(24)),
        ]);
        $call->people()->createMany(
            $people->push($starter)->unique('id')->map(fn (User $person) => ['user_id' => $person->id])->all(),
        );
        foreach ($people->where('id', '!=', $starter->id) as $person) {
            $this->push->later(
                $person,
                (string) tenant('company_name'),
                __(':name is calling you on video.', ['name' => "{$starter->name} ($title)"], $person->locale),
                $person->homeUrl(),
            );
        }

        return $call;
    }

    /** @return array{url: string, token: string} */
    public function join(GroupCall $call, User $user): array
    {
        $person = $this->person($call, $user);
        if (! $call->isOpen()) {
            throw new DomainException('The call has ended.');
        }
        if ($call->people()->present()->where('user_id', '!=', $user->id)->count() >= config('crm.video.group_max')) {
            throw new DomainException('The call is full.');
        }
        $this->leaveOthers($call, $user);
        if (! $person->joined_at || $person->left_at) {
            $person->update(['joined_at' => now(), 'left_at' => null, 'declined_at' => null, 'last_seen_at' => now()]);
        }
        if (! $call->started_at && $call->people()->present()->count() >= 2) {
            $call->update(['started_at' => now()]);
        }

        return ['url' => LiveKit::url(), 'token' => $this->liveKit->pass($call->room, "u{$user->id}", $user->name)];
    }

    /** The person's screen is still there. Ends the call when the wallet cannot pay the running minute. */
    public function seen(GroupCall $call, User $user): GroupCall
    {
        $person = $this->person($call, $user);
        if (! $call->isOpen()) {
            return $call;
        }
        if ($person->joined_at && ! $person->left_at) {
            $person->update(['last_seen_at' => now()]);
        }
        if ($call->started_at && $call->personMinutes() * $this->price() > (float) $this->tenant()->wallet_balance) {
            $this->end($call, 'wallet');
        } else {
            $this->endIfAlone($call);
        }

        return $call->refresh();
    }

    public function leave(GroupCall $call, User $user): void
    {
        $this->person($call, $user)->leave();
        if ($call->isOpen() && ($call->started_at || $call->started_by === $user->id)) {
            $this->endIfAlone($call);
        }
    }

    public function decline(GroupCall $call, User $user): void
    {
        $this->person($call, $user)->update(['declined_at' => now()]);
    }

    /** The call this person is invited to and not in, for the ringing pop-up. */
    public function invitationFor(User $user): ?GroupCall
    {
        return GroupCall::with('starter:id,name')
            ->where('status', 'open')
            ->where('started_by', '!=', $user->id)
            ->where('created_at', '>=', now()->subHours(4))
            ->whereHas('people', fn ($q) => $q->where('user_id', $user->id)->whereNull('declined_at')->whereNull('joined_at'))
            // Somebody is really in it
            ->whereHas('people', fn ($q) => $q->present())
            ->latest('id')
            ->first();
    }

    /** Every few minutes: calls whose browsers were closed. */
    public function closeForgotten(): int
    {
        $closed = 0;
        foreach (GroupCall::where('status', 'open')->get() as $call) {
            $this->endIfAlone($call);
            $closed += $call->refresh()->isOpen() ? 0 : 1;
        }

        return $closed;
    }

    private function endIfAlone(GroupCall $call): void
    {
        $present = $call->people()->present()->count();
        $isWaiting = ! $call->started_at && $present === 1 && $call->created_at->gt(now()->subMinutes(self::WAIT_MINUTES));
        if ($present >= 2 || $isWaiting) {
            return;
        }
        $this->end($call, 'left');
    }

    private function end(GroupCall $call, string $reason): void
    {
        // Only one request ends it
        if (! GroupCall::whereKey($call->id)->where('status', 'open')->update(['status' => 'ended', 'end_reason' => $reason])) {
            return;
        }
        $call->people()->get()->each->leave();
        $lastLeft = $call->people()->max('left_at');
        $call->refresh()->update(['ended_at' => $lastLeft ?? now()]);
        $this->charge($call);
        $this->countMinutes($call);
        try {
            $this->liveKit->closeRoom($call->room);
        } catch (Throwable $e) {
            report($e); // the passes run out by themselves
        }
    }

    /** Never more than the wallet has. */
    private function charge(GroupCall $call): void
    {
        $minutes = $call->started_at ? $call->personMinutes() : 0;
        $price = $this->price();
        if ($price > 0) {
            $minutes = min($minutes, max(0, (int) floor((float) $this->tenant()->wallet_balance / $price)));
        }
        $amount = round($minutes * $price, 2);
        if ($amount > 0) {
            $this->wallet->debit(
                $this->tenant(),
                $amount,
                'group_video',
                "group-video:{$call->id}",
                "{$call->title} · $minutes person-minutes",
            );
        }
        $call->update(['charged_minutes' => $minutes, 'charged_amount' => $amount]);
    }

    /** LiveKit counts also the person who waited alone. */
    private function countMinutes(GroupCall $call): void
    {
        if (($minutes = $call->personMinutes()) > 0) {
            GroupCallUsage::add((string) tenant('id'), $minutes);
        }
    }

    /** A person is in one call at a time. */
    private function leaveOthers(GroupCall $call, User $user): void
    {
        $others = GroupCallUser::with('call')
            ->where('user_id', $user->id)
            ->where('group_call_id', '!=', $call->id)
            ->whereNotNull('joined_at')
            ->whereNull('left_at')
            ->get();
        foreach ($others as $other) {
            $this->leave($other->call, $user);
        }
    }

    private function person(GroupCall $call, User $user): GroupCallUser
    {
        $person = $call->people()->where('user_id', $user->id)->first();
        abort_unless($person !== null, 403);

        return $person;
    }

    private function tenant(): Tenant
    {
        return Tenant::findOrFail(tenant('id'));
    }

    private function price(): float
    {
        return ServicePrices::of($this->tenant(), ServicePrices::GROUP_VIDEO);
    }
}
