<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin database — service requests of partners:
 *   tickets.type       what is asked for, see App\Models\Ticket::TYPES
 *   tickets.ticket_no  the ticket ID shown to everybody, e.g. SR-260001
 *   tickets.details    services / agent / number chosen in the request
 *   ticket_replies     every remark; status = the status it was changed to
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('ticket_no', 20)->nullable()->unique()->after('id');
            $table->string('type', 20)->default('technical')->after('partner_id');
            $table->json('details')->nullable()->after('subject');
        });
        Schema::table('ticket_replies', fn (Blueprint $table) => $table->string('status', 12)->nullable()->after('body'));

        foreach (DB::table('tickets')->orderBy('id')->get(['id', 'category', 'status', 'created_at']) as $ticket) {
            DB::table('tickets')
                ->where('id', $ticket->id)
                ->update([
                    'ticket_no' => 'SR-'.substr((string) $ticket->created_at, 2, 2).str_pad((string) $ticket->id, 4, '0', STR_PAD_LEFT),
                    'type' => $ticket->category === 'billing' ? 'billing' : 'technical',
                    'status' => $ticket->status === 'closed' ? 'resolved' : 'open',
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('ticket_replies', fn (Blueprint $table) => $table->dropColumn('status'));
        Schema::table('tickets', fn (Blueprint $table) => $table->dropColumn(['ticket_no', 'type', 'details']));
    }
};
