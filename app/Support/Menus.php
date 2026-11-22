<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * The Admin's menus that a sub-admin can be given, one by one.
 *   key => [section, label, paths under /admin]
 * A path that is in no menu (plan, wallet, settings) is for the Admin only.
 */
class Menus
{
    public const ALL = [
        'leads' => ['Calling', 'Leads', ['leads']],
        'calls' => ['Calling', 'Calls', ['calls']],
        'campaigns' => ['Calling', 'Campaigns', ['campaigns']],
        'tickets' => ['Calling', 'Service requests', ['tickets']],
        'chat' => ['Calling', 'Chat', ['chat']],
        'leaves' => ['Calling', 'Leave', ['leaves']],
        'notices' => ['Calling', 'Notices', ['notices']],
        'training' => ['Calling', 'Training', ['training']],
        'video' => ['Calling', 'Video calls', ['video-calls']],
        'agents' => ['ID creation', 'Agents', ['agents']],
        'partners' => ['ID creation', 'Partners', ['partners']],
        'services' => ['Services', 'Services and prices', ['services']],
        'requests' => ['Services', 'New registrations', ['requests']],
        'departments' => ['Services', 'Departments', ['groups']],
        'call_flows' => ['Services', 'Incoming calls', ['call-flows']],
        'numbers' => ['Services', 'Virtual numbers', ['numbers']],
        'report_calls' => ['Reports', 'Call summary', ['reports/calls']],
        'report_quality' => ['Reports', 'Quality', ['reports/quality']],
        'report_productivity' => ['Reports', 'Productivity', ['reports/productivity']],
        'report_attendance' => ['Reports', 'Attendance', ['reports/attendance']],
        'holidays' => ['Accounts', 'Assign holiday', ['holidays']],
        'payroll' => ['Accounts', 'Agent attendance and salary', ['payroll']],
        'remittances' => ['Accounts', 'Bank remittance', ['remittances']],
        'tds' => ['Accounts', 'TDS certificates', ['tds']],
        'documents' => ['Accounts', 'Agent and partner documents', ['papers', 'documents']],
        'invoices' => ['Accounts', 'Invoices', ['invoices']],
        'adverts' => ['Website', 'App banners', ['adverts']],
        'website' => ['Website', 'Website', ['website']],
    ];

    /** The menu a path belongs to: "admin/leads/5/reveal" → "leads". */
    public static function forPath(string $path): ?string
    {
        $path = Str::after($path, 'admin/');
        foreach (self::ALL as $key => [, , $prefixes]) {
            foreach ($prefixes as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    return $key;
                }
            }
        }

        return null;
    }

    /** May this person open the menu? The Admin may open everything. */
    public static function allows(User $user, ?string $menu): bool
    {
        return $user->isAdmin() || ($menu !== null && in_array($menu, $user->menus ?? [], true));
    }

    /** For the sub-admin form. @return list<array{key: string, section: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (string $key) => ['key' => $key, 'section' => self::ALL[$key][0], 'label' => self::ALL[$key][1]],
            array_keys(self::ALL),
        );
    }
}
