<?php

namespace App\Exports;

use App\Models\Central\Tenant;
use App\Models\User;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** Master Admin → Admins → Export to Excel: one row per Admin with its details, plan, wallet and agent counts. */
class AdminsExport implements FromArray, ShouldAutoSize, WithHeadings
{
    public function headings(): array
    {
        return [
            'Code',
            'Company',
            'Contact person',
            'Mobile',
            'Login email',
            'Partner',
            'Address',
            'PIN code',
            'State',
            'GSTIN',
            'Package',
            'Billing',
            'Valid till',
            'Status',
            'Wallet (₹)',
            'Human agents',
            'AI agents',
            'Video calls',
            'Created on',
        ];
    }

    public function array(): array
    {
        return Tenant::with(['package:id,name', 'softnitePartner:id,name'])
            ->orderBy('company_name')
            ->get()
            ->map(function (Tenant $t) {
                $agents = rescue(
                    fn () => $t->run(
                        fn () => [
                            User::where('role', User::AGENT)->where('is_active', true)->where('agent_kind', '!=', 'ai')->count(),
                            User::where('role', User::AGENT)->where('is_active', true)->where('agent_kind', 'ai')->count(),
                        ],
                    ),
                    ['', ''],
                    report: false,
                );

                return [
                    $t->id,
                    $t->company_name,
                    $t->contact_person,
                    $t->mobile,
                    $t->email,
                    $t->softnitePartner?->name,
                    $t->billing_address,
                    $t->billing_pincode,
                    $t->billing_state,
                    $t->billing_gstin,
                    $t->package?->name,
                    $t->paysFromWallet() ? 'Wallet' : 'Renewal bill',
                    $t->expiry_date?->format('d-m-Y'),
                    $t->status,
                    (float) $t->wallet_balance,
                    $agents[0],
                    $agents[1],
                    $t->video_enabled ? 'On' : 'Off',
                    $t->created_at?->format('d-m-Y'),
                ];
            })
            ->all();
    }
}
