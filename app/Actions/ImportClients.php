<?php

namespace App\Actions;

use App\Models\Client;
use App\Models\Workspace;
use App\Services\PlanEntitlements;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use SplFileObject;

class ImportClients
{
    public const MAX_ROWS = 1000;

    public function __construct(private readonly PlanEntitlements $entitlements) {}

    /**
     * @return array{
     *   preview: list<array{line: int, name: string, company_name: string, email: string, phone: string, error: ?string, duplicate: bool}>,
     *   total_rows: int,
     *   valid_count: int,
     *   invalid_count: int,
     *   duplicate_count: int
     * }
     */
    public function preview(string $path, Workspace $workspace): array
    {
        $parsed = $this->parse($path, $workspace);

        return [
            'preview' => array_slice($parsed['rows'], 0, 10),
            'total_rows' => $parsed['total_rows'],
            'valid_count' => $parsed['valid_count'],
            'invalid_count' => $parsed['invalid_count'],
            'duplicate_count' => $parsed['duplicate_count'],
        ];
    }

    /**
     * @return array{imported: int, skipped_duplicates: int, skipped_invalid: int, skipped_limit: int}
     */
    public function handle(string $path, Workspace $workspace): array
    {
        $parsed = $this->parse($path, $workspace);

        $imported = 0;
        $skippedLimit = 0;

        DB::transaction(function () use ($parsed, $workspace, &$imported, &$skippedLimit): void {
            $limit = $this->entitlements->limit($workspace, 'clients');
            $currentUsage = $this->entitlements->usage($workspace, 'clients');

            foreach ($parsed['rows'] as $row) {
                if ($row['error'] !== null || $row['duplicate']) {
                    continue;
                }

                if ($limit !== null && ($currentUsage + $imported) >= $limit) {
                    $skippedLimit++;

                    continue;
                }

                Client::withoutGlobalScope('workspace')->create([
                    'workspace_id' => $workspace->id,
                    'name' => $row['name'],
                    'company_name' => $row['company_name'] !== '' ? $row['company_name'] : null,
                    'email' => $row['email'] !== '' ? $row['email'] : null,
                    'phone' => $row['phone'] !== '' ? $row['phone'] : null,
                    'address' => $row['address'] !== '' ? $row['address'] : null,
                    'notes' => $row['notes'] !== '' ? $row['notes'] : null,
                ]);

                $imported++;
            }
        });

        return [
            'imported' => $imported,
            'skipped_duplicates' => $parsed['duplicate_count'],
            'skipped_invalid' => $parsed['invalid_count'],
            'skipped_limit' => $skippedLimit,
        ];
    }

    /**
     * @return array{
     *   rows: list<array{line: int, name: string, company_name: string, email: string, phone: string, address: string, notes: string, error: ?string, duplicate: bool}>,
     *   total_rows: int,
     *   valid_count: int,
     *   invalid_count: int,
     *   duplicate_count: int
     * }
     */
    private function parse(string $path, Workspace $workspace): array
    {
        $firstLine = '';
        $handle = fopen($path, 'r');
        if ($handle !== false) {
            $firstLine = (string) fgets($handle);
            fclose($handle);
        }

        $firstLine = (string) preg_replace('/^\xEF\xBB\xBF/', '', $firstLine);
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $file = new SplFileObject($path, 'r');
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl($delimiter);

        $header = null;
        $headerMap = [];
        $rows = [];
        $existingEmails = Client::withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->whereNotNull('email')
            ->pluck('email')
            ->map(fn (string $email): string => strtolower($email))
            ->flip()
            ->all();

        $seenEmails = [];
        $validCount = 0;
        $invalidCount = 0;
        $duplicateCount = 0;
        $lineNumber = 0;

        foreach ($file as $rawRow) {
            if (! is_array($rawRow) || $rawRow === [null]) {
                continue;
            }

            $lineNumber++;

            if ($header === null) {
                $header = array_map(function ($col, int $index): string {
                    $value = (string) $col;
                    if ($index === 0) {
                        $value = (string) preg_replace('/^\xEF\xBB\xBF/', '', $value);
                    }

                    return strtolower(trim($value));
                }, $rawRow, array_keys($rawRow));
                if (! in_array('name', $header, true)) {
                    throw ValidationException::withMessages([
                        'csvFile' => __('CSV header must include a "name" column.'),
                    ]);
                }
                foreach ($header as $index => $column) {
                    $headerMap[$column] = $index;
                }

                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                throw ValidationException::withMessages([
                    'csvFile' => __('CSV files may contain at most :max rows.', ['max' => self::MAX_ROWS]),
                ]);
            }

            $get = fn (string $col): string => isset($headerMap[$col]) ? trim((string) ($rawRow[$headerMap[$col]] ?? '')) : '';

            $name = $get('name');
            $companyName = $get('company_name');
            $email = $get('email');
            $phone = $get('phone');
            $address = $get('address');
            $notes = $get('notes');

            $validator = Validator::make([
                'name' => $name,
                'email' => $email !== '' ? $email : null,
            ], [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255'],
            ]);

            $error = $validator->fails() ? $validator->errors()->first() : null;
            $normalizedEmail = strtolower($email);
            $isDuplicate = $error === null && $normalizedEmail !== '' && (isset($existingEmails[$normalizedEmail]) || isset($seenEmails[$normalizedEmail]));

            if ($error !== null) {
                $invalidCount++;
            } elseif ($isDuplicate) {
                $duplicateCount++;
            } else {
                $validCount++;
                if ($normalizedEmail !== '') {
                    $seenEmails[$normalizedEmail] = true;
                }
            }

            $rows[] = [
                'line' => $lineNumber,
                'name' => $name,
                'company_name' => $companyName,
                'email' => $email,
                'phone' => $phone,
                'address' => $address,
                'notes' => $notes,
                'error' => $error,
                'duplicate' => $isDuplicate,
            ];
        }

        if ($header === null) {
            throw ValidationException::withMessages([
                'csvFile' => __('The uploaded CSV file is empty.'),
            ]);
        }

        return [
            'rows' => $rows,
            'total_rows' => count($rows),
            'valid_count' => $validCount,
            'invalid_count' => $invalidCount,
            'duplicate_count' => $duplicateCount,
        ];
    }
}
