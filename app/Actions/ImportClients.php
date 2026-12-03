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
     *   preview: list<array{line: int, type: string, name: string, legal_name: string, contact_name: string, email: string, phone: string, error: ?string, duplicate: bool}>,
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

                $isBusiness = $row['type'] === Client::TYPE_BUSINESS;

                Client::withoutGlobalScope('workspace')->create([
                    'workspace_id' => $workspace->id,
                    'type' => $row['type'],
                    'name' => $row['name'],
                    'legal_name' => $isBusiness && $row['legal_name'] !== '' ? $row['legal_name'] : null,
                    'tax_id' => $isBusiness && $row['tax_id'] !== '' ? $row['tax_id'] : null,
                    'address' => $row['address'] !== '' ? $row['address'] : null,
                    'billing_address' => $isBusiness && $row['billing_address'] !== '' ? $row['billing_address'] : null,
                    'contact_name' => $isBusiness && $row['contact_name'] !== '' ? $row['contact_name'] : null,
                    'contact_role' => $isBusiness && $row['contact_role'] !== '' ? $row['contact_role'] : null,
                    'email' => $row['email'] !== '' ? $row['email'] : null,
                    'phone' => $row['phone'] !== '' ? $row['phone'] : null,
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
     *   rows: list<array{line: int, type: string, name: string, legal_name: string, tax_id: string, address: string, billing_address: string, contact_name: string, contact_role: string, email: string, phone: string, notes: string, error: ?string, duplicate: bool}>,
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
            $legalName = $get('legal_name');
            $taxId = $get('tax_id');
            $address = $get('address');
            $billingAddress = $get('billing_address');
            $contactName = $get('contact_name');
            $contactRole = $get('contact_role');
            $email = $get('email');
            $phone = $get('phone');
            $notes = $get('notes');

            $rawType = strtolower($get('type'));
            $type = match (true) {
                in_array($rawType, Client::TYPES, true) => $rawType,
                $legalName !== '' || $contactName !== '' => Client::TYPE_BUSINESS,
                default => Client::TYPE_INDIVIDUAL,
            };

            $validator = Validator::make([
                'name' => $name,
                'email' => $email !== '' ? $email : null,
                'tax_id' => $taxId !== '' ? $taxId : null,
            ], [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255'],
                'tax_id' => ['nullable', 'string', 'max:32'],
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
                'type' => $type,
                'name' => $name,
                'legal_name' => $legalName,
                'tax_id' => $taxId,
                'address' => $address,
                'billing_address' => $billingAddress,
                'contact_name' => $contactName,
                'contact_role' => $contactRole,
                'email' => $email,
                'phone' => $phone,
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
