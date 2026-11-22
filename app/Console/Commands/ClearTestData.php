<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * After testing on the live server: wipe the test WORK of one Admin, keep the SETUP.
 *
 *   php artisan crm:clear-test-data {admin code}              leads, calls, chats, video calls, leave, notices, tickets, attendance
 *   php artisan crm:clear-test-data {admin code} --accounts   also salary slips, advances, invoices, documents, website sign-ups
 *
 * Always kept: users (Admin, sub-admins, agents, partners), settings and keys, campaigns + scripts, groups,
 * virtual numbers + IVR keys, holidays, DND list, salary profiles, website pages.
 * It asks you to type the Admin code before deleting anything. There is no undo — take a database backup first.
 */
class ClearTestData extends Command
{
    protected $signature = 'crm:clear-test-data {admin : the Admin code, e.g. softnite} {--accounts : also clear salary slips, invoices and documents}';

    protected $description = 'Delete test leads, calls, chats … of one Admin but keep users and settings';

    /** Work tables, children first. */
    private const WORK = [
        'ai_call_reviews',
        'quality_scores',
        'call_events',
        'call_logs',
        'lead_activities',
        'leads',
        'lead_imports',
        'chat_messages',
        'video_calls',
        'notice_reads',
        'notices',
        'leave_requests',
        'ticket_replies',
        'tickets',
        'agent_status_logs',
        'attendances',
        'audit_logs',
    ];

    private const ACCOUNTS = ['payslips', 'advances', 'invoices', 'documents', 'signups'];

    public function handle(): int
    {
        $tenant = Tenant::find($this->argument('admin'));
        if (! $tenant) {
            $this->error('No Admin with this code.');

            return self::FAILURE;
        }
        $tables = [...self::WORK, ...$this->option('accounts') ? self::ACCOUNTS : []];

        $tenant->run(function () use ($tables) {
            $this->table(
                ['Table', 'Rows to delete'],
                collect($tables)->filter(fn ($t) => Schema::hasTable($t))->map(fn ($t) => [$t, DB::table($t)->count()]),
            );
        });

        $typed = $this->ask("Type the Admin code \"{$tenant->id}\" to delete these rows (anything else cancels)");
        if ($typed !== $tenant->id) {
            $this->info('Cancelled. Nothing was deleted.');

            return self::SUCCESS;
        }

        $tenant->run(function () use ($tenant, $tables) {
            Schema::disableForeignKeyConstraints();
            foreach ($tables as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }
            Schema::enableForeignKeyConstraints();
            // Agents start fresh: offline, no open status.
            DB::table('users')
                ->where('role', 'agent')
                ->update(['status' => 'offline', 'status_changed_at' => null, 'last_seen_at' => null]);
            // Files of the deleted rows.
            Storage::disk('local')->deleteDirectory('video-calls/'.$tenant->id);
            if ($this->option('accounts')) {
                Storage::disk('local')->deleteDirectory('documents/'.$tenant->id);
            }
        });

        $this->info('Test data cleared. Users and settings are kept.');

        return self::SUCCESS;
    }
}
