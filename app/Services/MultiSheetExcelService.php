<?php

namespace App\Services;

use App\Filament\Imports\GuestImporter;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Table;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MultiSheetExcelService
{
    /**
     * Generate the multi-sheet Excel template and return the temporary file path.
     */
    public function generateTemplate(): string
    {
        $spreadsheet = new Spreadsheet;

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
        ];

        // Sheet 1: Panduan
        $guide = $spreadsheet->getActiveSheet();
        $guide->setTitle('Panduan');
        $guide->fromArray([
            ['PANDUAN TEMPLATE IMPORT MULTI-SHEET', ''],
            ['Sheet', 'Keterangan & Aturan Pengisian'],
            ['1. Tenants', 'Berisi daftar rekanan/pengundang. nama_tenant wajib unik. Jika tenant sudah ada di sistem, sistem akan memakai data yang ada & memperbarui kuota acara.'],
            ['2. Tables', 'Berisi daftar meja untuk acara yang dipilih saat upload. nama_meja wajib unik dalam acara tersebut. kapasitas wajib angka (> 0).'],
            ['3. Guests', 'Berisi daftar tamu. Kolom nama_tenant dan nama_meja memiliki dropdown otomatis dari sheet Tenants & Tables agar tidak typo.'],
            ['Catatan Penting', 'Acara (Event) dipilih langsung di form upload pada aplikasi (tidak perlu ditulis berulang di Excel).'],
            ['Format No HP', 'Gunakan tanda petik tunggal di depan atau format Text agar angka 0 di depan tidak hilang (contoh: 081234567890).'],
            ['Jenis Kelamin', 'Isi dengan L (Laki-laki) atau P (Perempuan), atau kosongkan jika tidak diketahui.'],
        ], null, 'A1');
        $guide->getStyle('A1:B1')->applyFromArray($headerStyle);
        $guide->getStyle('A2:B2')->applyFromArray($headerStyle);
        $guide->getColumnDimension('A')->setWidth(22);
        $guide->getColumnDimension('B')->setWidth(110);
        $guide->getStyle('B2:B8')->getAlignment()->setWrapText(true);

        // Sheet 2: Tenants
        $tenants = $spreadsheet->createSheet();
        $tenants->setTitle('Tenants');
        $tenants->fromArray([
            ['nama_tenant', 'contact_person', 'kuota_undangan'],
            ['Bank BRI', 'Budi Hartono', 50],
            ['Bank Mandiri', 'Siti Aminah', 30],
        ], null, 'A1');
        $tenants->getStyle('A1:C1')->applyFromArray($headerStyle);
        $tenants->freezePane('A2');
        foreach (['A' => 28, 'B' => 25, 'C' => 18] as $col => $width) {
            $tenants->getColumnDimension($col)->setWidth($width);
        }

        // Sheet 3: Tables
        $tables = $spreadsheet->createSheet();
        $tables->setTitle('Tables');
        $tables->fromArray([
            ['nama_meja', 'kapasitas', 'zona', 'pic_name'],
            ['VIP 1', 10, 'VIP', 'Andi'],
            ['Meja 01', 8, 'Reguler', 'Dewi'],
        ], null, 'A1');
        $tables->getStyle('A1:D1')->applyFromArray($headerStyle);
        $tables->freezePane('A2');
        foreach (['A' => 22, 'B' => 14, 'C' => 18, 'D' => 22] as $col => $width) {
            $tables->getColumnDimension($col)->setWidth($width);
        }

        // Sheet 4: Guests
        $guests = $spreadsheet->createSheet();
        $guests->setTitle('Guests');
        $guests->fromArray([
            ['nama_tamu', 'no_hp', 'jenis_kelamin', 'pekerjaan', 'dewasa_pax', 'anak_pax', 'nama_tenant', 'nama_meja'],
            ['Heri Ridwan', '081234567890', 'L', 'Direktur', 2, 0, 'Bank BRI', 'VIP 1'],
            ['Eva Tanuar', '081298765432', 'P', 'Manager', 1, 1, 'Bank Mandiri', 'Meja 01'],
        ], null, 'A1');
        $guests->setCellValueExplicit('B2', '081234567890', DataType::TYPE_STRING);
        $guests->setCellValueExplicit('B3', '081298765432', DataType::TYPE_STRING);
        $guests->getStyle('A1:H1')->applyFromArray($headerStyle);
        $guests->freezePane('A2');
        foreach (['A' => 26, 'B' => 18, 'C' => 16, 'D' => 18, 'E' => 14, 'F' => 12, 'G' => 24, 'H' => 20] as $col => $width) {
            $guests->getColumnDimension($col)->setWidth($width);
        }

        for ($r = 2; $r <= 200; $r++) {
            $vGender = $guests->getCell("C{$r}")->getDataValidation();
            $vGender->setType(DataValidation::TYPE_LIST);
            $vGender->setAllowBlank(true);
            $vGender->setShowDropDown(true);
            $vGender->setFormula1('"L,P"');

            $vTenant = $guests->getCell("G{$r}")->getDataValidation();
            $vTenant->setType(DataValidation::TYPE_LIST);
            $vTenant->setAllowBlank(true);
            $vTenant->setShowDropDown(true);
            $vTenant->setFormula1('=Tenants!$A$2:$A$500');

            $vTable = $guests->getCell("H{$r}")->getDataValidation();
            $vTable->setType(DataValidation::TYPE_LIST);
            $vTable->setAllowBlank(true);
            $vTable->setShowDropDown(true);
            $vTable->setFormula1('=Tables!$A$2:$A$500');
        }

        $spreadsheet->setActiveSheetIndex(1);

        $tempPath = storage_path('app/temp_template_multi_sheet_'.Str::random(8).'.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return $tempPath;
    }

    /**
     * Import Tenants, Tables, and Guests from a multi-sheet Excel file in a single transaction.
     *
     * @return array{
     *     success: bool,
     *     tenants_count: int,
     *     tables_count: int,
     *     guests_count: int,
     *     errors: list<string>
     * }
     */
    public function import(
        string $filePath,
        int $eventId,
        int $adminUserId,
        int $defaultAdultPax = 2,
        int $defaultChildPax = 0
    ): array {
        $errors = [];

        try {
            $spreadsheet = IOFactory::load($filePath);
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'tenants_count' => 0,
                'tables_count' => 0,
                'guests_count' => 0,
                'errors' => ['File Excel tidak dapat dibaca: '.$e->getMessage()],
            ];
        }

        $tenantsSheet = $this->findSheetByName($spreadsheet, 'Tenants');
        $tablesSheet = $this->findSheetByName($spreadsheet, 'Tables');
        $guestsSheet = $this->findSheetByName($spreadsheet, 'Guests');

        if (! $tenantsSheet) {
            $errors[] = 'Sheet "Tenants" tidak ditemukan di file Excel.';
        }
        if (! $tablesSheet) {
            $errors[] = 'Sheet "Tables" tidak ditemukan di file Excel.';
        }
        if (! $guestsSheet) {
            $errors[] = 'Sheet "Guests" tidak ditemukan di file Excel.';
        }

        if (! empty($errors)) {
            return [
                'success' => false,
                'tenants_count' => 0,
                'tables_count' => 0,
                'guests_count' => 0,
                'errors' => $errors,
            ];
        }

        $tenantRows = $this->parseSheetRows($tenantsSheet, ['nama_tenant'], $errors, 'Tenants');
        $tableRows = $this->parseSheetRows($tablesSheet, ['nama_meja', 'kapasitas'], $errors, 'Tables');
        $guestRows = $this->parseSheetRows($guestsSheet, ['nama_tamu'], $errors, 'Guests');

        if (! empty($errors)) {
            return [
                'success' => false,
                'tenants_count' => 0,
                'tables_count' => 0,
                'guests_count' => 0,
                'errors' => $errors,
            ];
        }

        $tenantsCount = 0;
        $tablesCount = 0;
        $guestsCount = 0;

        DB::beginTransaction();

        try {
            $tenantMap = $this->processTenantsSheet($tenantRows, $eventId, $adminUserId, $errors, $tenantsCount);
            $tableMap = $this->processTablesSheet($tableRows, $eventId, $errors, $tablesCount);
            $this->processGuestsSheet(
                $guestRows,
                $eventId,
                $tenantMap,
                $tableMap,
                $defaultAdultPax,
                $defaultChildPax,
                $errors,
                $guestsCount
            );

            if (! empty($errors)) {
                DB::rollBack();

                return [
                    'success' => false,
                    'tenants_count' => 0,
                    'tables_count' => 0,
                    'guests_count' => 0,
                    'errors' => $errors,
                ];
            }

            DB::commit();

            ActivityLog::record(
                'multi_sheet_import',
                "Import Multi-Sheet: {$tenantsCount} tenant, {$tablesCount} meja, {$guestsCount} tamu",
                null,
                [
                    'event_id' => $eventId,
                    'tenants_count' => $tenantsCount,
                    'tables_count' => $tablesCount,
                    'guests_count' => $guestsCount,
                ]
            );

            return [
                'success' => true,
                'tenants_count' => $tenantsCount,
                'tables_count' => $tablesCount,
                'guests_count' => $guestsCount,
                'errors' => [],
            ];
        } catch (\Throwable $e) {
            DB::rollBack();

            return [
                'success' => false,
                'tenants_count' => 0,
                'tables_count' => 0,
                'guests_count' => 0,
                'errors' => ['Terjadi kesalahan sistem saat import: '.$e->getMessage()],
            ];
        }
    }

    protected function findSheetByName(Spreadsheet $spreadsheet, string $targetName): ?Worksheet
    {
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if (mb_strtolower(trim($sheet->getTitle())) === mb_strtolower($targetName)) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * Parse worksheet rows keyed by normalized header names, skipping completely blank rows.
     *
     * @param  list<string>  $requiredHeaders
     * @param  list<string>  $errors
     * @return list<array{row_number: int, data: array<string, mixed>}>
     */
    protected function parseSheetRows(
        Worksheet $sheet,
        array $requiredHeaders,
        array &$errors,
        string $sheetLabel
    ): array {
        $rawRows = $sheet->toArray(null, true, true, false);
        if (empty($rawRows)) {
            $errors[] = "Sheet \"{$sheetLabel}\" kosong (tidak ada baris header).";

            return [];
        }

        $headerRow = array_shift($rawRows);
        $headers = [];
        foreach ($headerRow as $index => $headerValue) {
            $normalized = mb_strtolower(trim((string) $headerValue));
            if ($normalized !== '') {
                $headers[$index] = $normalized;
            }
        }

        foreach ($requiredHeaders as $requiredHeader) {
            if (! in_array($requiredHeader, $headers, true)) {
                $errors[] = "Sheet \"{$sheetLabel}\" wajib memiliki kolom \"{$requiredHeader}\".";
            }
        }

        $parsed = [];
        foreach ($rawRows as $rowOffset => $row) {
            $rowNumber = $rowOffset + 2;
            $assoc = [];
            $hasAnyValue = false;

            foreach ($headers as $colIndex => $colName) {
                $value = $row[$colIndex] ?? null;
                if ($value !== null && trim((string) $value) !== '') {
                    $hasAnyValue = true;
                }
                $assoc[$colName] = is_string($value) ? trim($value) : $value;
            }

            if ($hasAnyValue) {
                $parsed[] = [
                    'row_number' => $rowNumber,
                    'data' => $assoc,
                ];
            }
        }

        return $parsed;
    }

    /**
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @param  list<string>  $errors
     * @return array<string, Tenant>
     */
    protected function processTenantsSheet(
        array $rows,
        int $eventId,
        int $adminUserId,
        array &$errors,
        int &$processedCount
    ): array {
        $tenantMap = [];
        $seenInSheet = [];

        foreach ($rows as $row) {
            $rowNum = $row['row_number'];
            $data = $row['data'];
            $name = trim((string) ($data['nama_tenant'] ?? ''));

            if ($name === '') {
                $errors[] = "Sheet Tenants baris {$rowNum}: nama_tenant wajib diisi.";

                continue;
            }

            if (mb_strlen($name) > 255) {
                $errors[] = "Sheet Tenants baris {$rowNum}: nama_tenant maksimal 255 karakter.";

                continue;
            }

            $key = mb_strtolower($name);
            if (isset($seenInSheet[$key])) {
                $errors[] = "Sheet Tenants baris {$rowNum}: nama_tenant \"{$name}\" duplikat di dalam sheet.";

                continue;
            }
            $seenInSheet[$key] = true;

            $rawQuota = $data['kuota_undangan'] ?? null;
            if ($rawQuota !== null && $rawQuota !== '') {
                if (! is_numeric($rawQuota) || (int) $rawQuota < 0 || (string) (int) $rawQuota !== trim((string) $rawQuota)) {
                    $errors[] = "Sheet Tenants baris {$rowNum}: kuota_undangan harus berupa angka bulat >= 0.";

                    continue;
                }
                $quota = (int) $rawQuota;
            } else {
                $quota = 50;
            }

            $contactPerson = isset($data['contact_person']) && trim((string) $data['contact_person']) !== ''
                ? trim((string) $data['contact_person'])
                : null;

            $tenant = Tenant::whereRaw('LOWER(name) = ?', [$key])->first();
            if (! $tenant) {
                $tenant = Tenant::create([
                    'user_id' => $adminUserId,
                    'name' => $name,
                    'contact_person' => $contactPerson,
                ]);
            } elseif ($contactPerson !== null) {
                $tenant->update(['contact_person' => $contactPerson]);
            }

            $existingPivot = DB::table('event_tenant')
                ->where('event_id', $eventId)
                ->where('tenant_id', $tenant->id)
                ->first();

            if ($existingPivot) {
                DB::table('event_tenant')
                    ->where('id', $existingPivot->id)
                    ->update(['quota' => $quota, 'updated_at' => now()]);
            } else {
                DB::table('event_tenant')->insert([
                    'event_id' => $eventId,
                    'tenant_id' => $tenant->id,
                    'quota' => $quota,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $tenantMap[$key] = $tenant;
            $processedCount++;
        }

        return $tenantMap;
    }

    /**
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @param  list<string>  $errors
     * @return array<string, Table>
     */
    protected function processTablesSheet(
        array $rows,
        int $eventId,
        array &$errors,
        int &$processedCount
    ): array {
        $tableMap = [];
        $seenInSheet = [];

        foreach ($rows as $row) {
            $rowNum = $row['row_number'];
            $data = $row['data'];
            $name = trim((string) ($data['nama_meja'] ?? ''));

            if ($name === '') {
                $errors[] = "Sheet Tables baris {$rowNum}: nama_meja wajib diisi.";

                continue;
            }

            if (mb_strlen($name) > 255) {
                $errors[] = "Sheet Tables baris {$rowNum}: nama_meja maksimal 255 karakter.";

                continue;
            }

            $key = mb_strtolower($name);
            if (isset($seenInSheet[$key])) {
                $errors[] = "Sheet Tables baris {$rowNum}: nama_meja \"{$name}\" duplikat di dalam sheet.";

                continue;
            }
            $seenInSheet[$key] = true;

            $rawCapacity = $data['kapasitas'] ?? null;
            if ($rawCapacity === null || $rawCapacity === '' || ! is_numeric($rawCapacity) || (int) $rawCapacity < 1) {
                $errors[] = "Sheet Tables baris {$rowNum}: kapasitas wajib diisi dengan angka >= 1.";

                continue;
            }
            $capacity = (int) $rawCapacity;

            $zone = isset($data['zona']) && trim((string) $data['zona']) !== ''
                ? trim((string) $data['zona'])
                : null;
            $picName = isset($data['pic_name']) && trim((string) $data['pic_name']) !== ''
                ? trim((string) $data['pic_name'])
                : null;

            $table = Table::where('event_id', $eventId)
                ->whereRaw('LOWER(name) = ?', [$key])
                ->first();

            if (! $table) {
                $table = Table::create([
                    'event_id' => $eventId,
                    'name' => $name,
                    'capacity' => $capacity,
                    'zone' => $zone,
                    'pic_name' => $picName,
                ]);
            } else {
                $updates = ['capacity' => $capacity];
                if ($zone !== null) {
                    $updates['zone'] = $zone;
                }
                if ($picName !== null) {
                    $updates['pic_name'] = $picName;
                }
                $table->update($updates);
            }

            $tableMap[$key] = $table;
            $processedCount++;
        }

        return $tableMap;
    }

    /**
     * @param  list<array{row_number: int, data: array<string, mixed>}>  $rows
     * @param  array<string, Tenant>  $tenantMap
     * @param  array<string, Table>  $tableMap
     * @param  list<string>  $errors
     */
    protected function processGuestsSheet(
        array $rows,
        int $eventId,
        array $tenantMap,
        array $tableMap,
        int $defaultAdultPax,
        int $defaultChildPax,
        array &$errors,
        int &$processedCount
    ): void {
        foreach ($rows as $row) {
            $rowNum = $row['row_number'];
            $data = $row['data'];
            $name = trim((string) ($data['nama_tamu'] ?? ''));

            if ($name === '') {
                $errors[] = "Sheet Guests baris {$rowNum}: nama_tamu wajib diisi.";

                continue;
            }

            if (mb_strlen($name) > 255) {
                $errors[] = "Sheet Guests baris {$rowNum}: nama_tamu maksimal 255 karakter.";

                continue;
            }

            $rawGender = isset($data['jenis_kelamin']) && trim((string) $data['jenis_kelamin']) !== ''
                ? trim((string) $data['jenis_kelamin'])
                : null;
            $gender = GuestImporter::normalizeGender($rawGender);
            if ($rawGender !== null && $gender === null) {
                $errors[] = "Sheet Guests baris {$rowNum}: jenis_kelamin \"{$rawGender}\" tidak valid (gunakan L atau P).";

                continue;
            }

            $rawAdult = $data['dewasa_pax'] ?? null;
            if ($rawAdult !== null && $rawAdult !== '' && (! is_numeric($rawAdult) || (int) $rawAdult < 0)) {
                $errors[] = "Sheet Guests baris {$rowNum}: dewasa_pax harus berupa angka >= 0.";

                continue;
            }
            $adultPax = ($rawAdult !== null && $rawAdult !== '') ? (int) $rawAdult : $defaultAdultPax;

            $rawChild = $data['anak_pax'] ?? null;
            if ($rawChild !== null && $rawChild !== '' && (! is_numeric($rawChild) || (int) $rawChild < 0)) {
                $errors[] = "Sheet Guests baris {$rowNum}: anak_pax harus berupa angka >= 0.";

                continue;
            }
            $childPax = ($rawChild !== null && $rawChild !== '') ? (int) $rawChild : $defaultChildPax;

            // Resolve Tenant
            $tenantId = null;
            $tenantName = trim((string) ($data['nama_tenant'] ?? ''));
            if ($tenantName !== '') {
                $tenantKey = mb_strtolower($tenantName);
                $tenant = $tenantMap[$tenantKey] ?? Tenant::whereRaw('LOWER(name) = ?', [$tenantKey])->first();

                if (! $tenant) {
                    $errors[] = "Sheet Guests baris {$rowNum}: nama_tenant \"{$tenantName}\" tidak ditemukan di sheet Tenants maupun database.";

                    continue;
                }
                $tenantId = $tenant->id;
            }

            // Resolve Table
            $table = null;
            $tableName = trim((string) ($data['nama_meja'] ?? ''));
            if ($tableName !== '') {
                $tableKey = mb_strtolower($tableName);
                $table = $tableMap[$tableKey] ?? Table::where('event_id', $eventId)
                    ->whereRaw('LOWER(name) = ?', [$tableKey])
                    ->first();

                if (! $table) {
                    $errors[] = "Sheet Guests baris {$rowNum}: nama_meja \"{$tableName}\" tidak ditemukan di sheet Tables maupun acara ini.";

                    continue;
                }
            }

            $rawPhone = isset($data['no_hp']) && trim((string) $data['no_hp']) !== ''
                ? trim((string) $data['no_hp'])
                : null;
            $cleanPhone = $rawPhone ? preg_replace('/[^0-9]/', '', $rawPhone) : null;

            if (! empty($cleanPhone)) {
                $criteria = [
                    'event_id' => $eventId,
                    'tenant_id' => $tenantId,
                    'phone' => $rawPhone,
                ];
            } else {
                $criteria = [
                    'event_id' => $eventId,
                    'tenant_id' => $tenantId,
                    'name' => $name,
                ];
            }

            $guest = Guest::firstOrNew($criteria);

            if (! $guest->exists && $tenantId !== null) {
                $eventTenant = DB::table('event_tenant')
                    ->where('event_id', $eventId)
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($eventTenant && (int) $eventTenant->quota > 0) {
                    $currentCount = Guest::where('event_id', $eventId)
                        ->where('tenant_id', $tenantId)
                        ->count();

                    if ($currentCount >= (int) $eventTenant->quota) {
                        $errors[] = "Sheet Guests baris {$rowNum}: kuota undangan ({$eventTenant->quota}) untuk tenant \"{$tenantName}\" sudah tercapai.";

                        continue;
                    }
                }
            }

            if ($table !== null) {
                $table->load('guests.attendance');
                $occupied = $table->getOccupiedSeats();
                if ($guest->exists && $guest->table_id === $table->id) {
                    $previousPax = ($guest->is_attended && $guest->attendance)
                        ? ((int) $guest->attendance->adult_count + (int) $guest->attendance->child_count)
                        : ((int) $guest->adult_pax + (int) $guest->child_pax);
                    $occupied = max(0, $occupied - $previousPax);
                }

                $neededPax = $adultPax + $childPax;
                if (($occupied + $neededPax) > $table->capacity) {
                    $errors[] = "Sheet Guests baris {$rowNum}: kapasitas meja \"{$table->name}\" tidak cukup (kapasitas {$table->capacity}, terisi {$occupied}, butuh {$neededPax}).";

                    continue;
                }
            }

            if (! $guest->exists) {
                $guest->qr_code = (string) Str::uuid();
                $guest->is_attended = false;
            }

            $guest->name = $name;
            $guest->phone = $rawPhone;
            $guest->gender = $gender;
            $guest->job_type = isset($data['pekerjaan']) && trim((string) $data['pekerjaan']) !== ''
                ? trim((string) $data['pekerjaan'])
                : null;
            $guest->adult_pax = $adultPax;
            $guest->child_pax = $childPax;
            $guest->table_id = $table?->id;
            $guest->save();

            $processedCount++;
        }
    }
}
