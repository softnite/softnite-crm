<?php

namespace App\Services\Numbers;

use App\Imports\PlainRows;
use App\Models\Central\PhoneNumber;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Numbers from an Excel / CSV file. Columns: number, type (incoming / outgoing), operator, remark.
 * Wrong rows are skipped and reported with their row number; numbers already in the list stay as they are.
 */
class NumberUpload
{
    /** @return array{added: int, problems: string[]} */
    public function import(UploadedFile $file): array
    {
        $rows = Excel::toArray(new PlainRows, $file)[0] ?? [];
        $headings = array_map(fn ($heading) => Str::snake(strtolower(trim((string) $heading))), array_shift($rows) ?? []);
        $added = 0;
        $problems = [];

        foreach ($rows as $index => $row) {
            $row = array_combine($headings, array_pad(array_slice($row, 0, count($headings)), count($headings), null));
            $raw = trim((string) ($row['number'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $number = self::cleanNumber($raw);
            $direction = self::direction((string) ($row['type'] ?? ''));
            $problem = match (true) {
                strlen($number) < 8 || strlen($number) > 15 => __(':number is not a phone number', ['number' => $raw]),
                $direction === null => __('type must be incoming or outgoing'),
                PhoneNumber::where('number', $number)->exists() => __(':number is already in the list', ['number' => $number]),
                default => null,
            };
            if ($problem) {
                $problems[] = __('Row :row', ['row' => $index + 2]).': '.$problem;

                continue;
            }
            PhoneNumber::create([
                'number' => $number,
                'direction' => $direction,
                'is_active' => true,
                'operator' => Str::limit(trim((string) ($row['operator'] ?? '')), 40, '') ?: null,
                'remark' => Str::limit(trim((string) ($row['remark'] ?? '')), 150, '') ?: null,
            ]);
            $added++;
        }

        return ['added' => $added, 'problems' => $problems];
    }

    /** Mobile numbers lose +91; landline / toll-free numbers keep all digits. */
    public static function cleanNumber(string $raw): string
    {
        $clean = Phone::clean($raw);

        return strlen($clean) === 10 ? $clean : preg_replace('/\D/', '', $raw);
    }

    private static function direction(string $type): ?string
    {
        $type = strtolower(trim($type));

        return match (true) {
            str_starts_with($type, 'in') => PhoneNumber::IN,
            str_starts_with($type, 'out') => PhoneNumber::OUT,
            default => null,
        };
    }
}
