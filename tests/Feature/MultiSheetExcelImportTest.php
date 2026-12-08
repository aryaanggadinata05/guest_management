<?php

namespace Tests\Feature;

use App\Filament\Resources\GuestResource\Pages\ListGuests;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MultiSheetExcelService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class MultiSheetExcelImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_generate_template_contains_expected_sheets(): void
    {
        $service = new MultiSheetExcelService;
        $path = $service->generateTemplate();

        try {
            $this->assertFileExists($path);
            $spreadsheet = IOFactory::load($path);
            $titles = array_map(fn ($s) => $s->getTitle(), $spreadsheet->getAllSheets());

            $this->assertSame(['Panduan', 'Tenants', 'Tables', 'Guests'], $titles);
        } finally {
            @unlink($path);
        }
    }

    public function test_multi_sheet_import_creates_linked_tenants_tables_and_guests(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $event = Event::create([
            'name' => 'Annual Gala',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $filePath = $this->createExcelFile([
            'Tenants' => [
                ['nama_tenant', 'contact_person', 'kuota_undangan'],
                ['Bank BRI', 'Budi', 5],
            ],
            'Tables' => [
                ['nama_meja', 'kapasitas', 'zona', 'pic_name'],
                ['VIP 1', 10, 'VIP', 'Andi'],
            ],
            'Guests' => [
                ['nama_tamu', 'no_hp', 'jenis_kelamin', 'pekerjaan', 'dewasa_pax', 'anak_pax', 'nama_tenant', 'nama_meja'],
                ['Heri Ridwan', '081234567890', 'L', 'Direktur', 2, 1, 'Bank BRI', 'VIP 1'],
            ],
        ]);

        try {
            $result = (new MultiSheetExcelService)->import($filePath, $event->id, $admin->id);

            $this->assertTrue($result['success']);
            $this->assertSame(1, $result['tenants_count']);
            $this->assertSame(1, $result['tables_count']);
            $this->assertSame(1, $result['guests_count']);

            $tenant = Tenant::where('name', 'Bank BRI')->firstOrFail();
            $table = Table::where('event_id', $event->id)->where('name', 'VIP 1')->firstOrFail();
            $guest = Guest::where('event_id', $event->id)->where('name', 'Heri Ridwan')->firstOrFail();

            $this->assertSame($tenant->id, $guest->tenant_id);
            $this->assertSame($table->id, $guest->table_id);
            $this->assertSame('L', $guest->gender);
            $this->assertSame(2, $guest->adult_pax);
            $this->assertSame(1, $guest->child_pax);

            $pivot = DB::table('event_tenant')
                ->where('event_id', $event->id)
                ->where('tenant_id', $tenant->id)
                ->first();
            $this->assertNotNull($pivot);
            $this->assertSame(5, (int) $pivot->quota);
        } finally {
            @unlink($filePath);
        }
    }

    public function test_multi_sheet_import_rolls_back_all_tables_when_any_row_is_invalid(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $event = Event::create([
            'name' => 'Annual Gala',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);

        $filePath = $this->createExcelFile([
            'Tenants' => [
                ['nama_tenant', 'contact_person', 'kuota_undangan'],
                ['Bank Mandiri', 'Siti', 10],
            ],
            'Tables' => [
                ['nama_meja', 'kapasitas', 'zona', 'pic_name'],
                ['Meja 01', 2, 'Reguler', 'Dewi'],
            ],
            'Guests' => [
                ['nama_tamu', 'no_hp', 'jenis_kelamin', 'pekerjaan', 'dewasa_pax', 'anak_pax', 'nama_tenant', 'nama_meja'],
                ['Tamu 1', '081111111111', 'L', 'Staff', 3, 0, 'Bank Mandiri', 'Meja 01'],
            ],
        ]);

        try {
            $result = (new MultiSheetExcelService)->import($filePath, $event->id, $admin->id);

            $this->assertFalse($result['success']);
            $this->assertNotEmpty($result['errors']);
            $this->assertStringContainsString('kapasitas meja', $result['errors'][0]);

            $this->assertDatabaseCount('tenants', 0);
            $this->assertDatabaseCount('tables', 0);
            $this->assertDatabaseCount('guests', 0);
        } finally {
            @unlink($filePath);
        }
    }

    public function test_only_admin_can_see_import_multi_sheet_action(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $tenant = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank BRI']);
        $tenantUser = User::factory()->create(['role' => 'tenant', 'tenant_id' => $tenant->id, 'is_active' => true]);

        $this->actingAs($admin);
        Livewire::test(ListGuests::class)
            ->assertTableActionVisible('import_multi_sheet');

        $this->actingAs($tenantUser);
        Livewire::test(ListGuests::class)
            ->assertTableActionHidden('import_multi_sheet');
    }

    /**
     * @param  array<string, list<list<mixed>>>  $sheets
     */
    protected function createExcelFile(array $sheets): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        foreach ($sheets as $title => $rows) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($title);
            $sheet->fromArray($rows, null, 'A1');
        }

        $path = sys_get_temp_dir().'/test_multi_sheet_'.uniqid().'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }
}
