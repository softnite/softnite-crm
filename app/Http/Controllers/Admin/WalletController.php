<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: my wallet balance, the paid services I have, and every credit / debit. Money is added by Softnite. */
class WalletController extends Controller
{
    public function index(): Response
    {
        $tenant = Tenant::findOrFail(tenant('id'));

        return Inertia::render('admin/Wallet', [
            'balance' => (float) $tenant->wallet_balance,
            'videoEnabled' => (bool) $tenant->video_enabled,
            'videoRate' => (float) $tenant->video_rate_per_minute,
            'transactions' => $tenant->walletTransactions()->latest('id')->paginate(30)->through(fn ($t) => $t->toListArray()),
        ]);
    }
}
