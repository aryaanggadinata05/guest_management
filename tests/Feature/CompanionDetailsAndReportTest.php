<?php

namespace Tests\Feature;

use App\Filament\Pages\AttendanceReport;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class CompanionDetailsAndReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_companion_optional_phone_gender_and_notes_in_scan_and_walkin(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $event = Event::create([
            'name' => 'Gala Dinner',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);
        $table = Table::create(['event_id' => $event->id, 'name' => 'VIP 1', 'capacity' => 10]);

        $parent1 = Guest::create([
            'event_id' => $event->id,
            'table_id' => $table->id,
            'name' => 'Ronald Lim',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        // Skenario 1 dengan phone, gender ('Perempuan' dinormalisasi -> 'P'), dan notes
        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $parent1->id,
                'name' => 'Ronald Lim',
                'adult_count' => 2,
                'child_count' => 0,
                'table_id' => $table->id,
                'companion_name' => 'Mei Ling',
                'companion_phone' => '081234567890',
                'companion_gender' => 'Perempuan',
                'companion_note' => 'Istri',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $companion1 = Guest::where('parent_guest_id', $parent1->id)->firstOrFail();
        $this->assertSame('081234567890', $companion1->phone);
        $this->assertSame('P', $companion1->gender);
        $this->assertSame('Istri', $companion1->notes);
        $this->assertSame('Pendamping dari: Ronald Lim — Istri', $companion1->getReportDescription());

        // Walk-In Mode 2 tanpa phone, gender, notes (semua null)
        $parent2 = Guest::create([
            'event_id' => $event->id,
            'table_id' => $table->id,
            'name' => 'Hendra Wijaya',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/walk-in', [
                'event_id' => $event->id,
                'walkin_mode' => 'companion',
                'parent_guest_id' => $parent2->id,
                'name' => 'Rekan Hendra',
                'adult_count' => 1,
                'child_count' => 0,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $companion2 = Guest::where('parent_guest_id', $parent2->id)->firstOrFail();
        $this->assertNull($companion2->phone);
        $this->assertNull($companion2->gender);
        $this->assertNull($companion2->notes);
        $this->assertSame('Pendamping dari: Hendra Wijaya', $companion2->getReportDescription());
    }

    public function test_attendance_report_web_view_filters_kpi_and_role_access(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $tenantA = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank BRI']);
        $tenantB = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank Mandiri']);
        $tenantUser = User::factory()->create(['role' => 'tenant', 'tenant_id' => $tenantA->id, 'is_active' => true]);
        $officer = User::factory()->create(['role' => 'register', 'is_active' => true]);

        $event = Event::create([
            'name' => 'Annual Gala',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);
        $tableA = Table::create(['event_id' => $event->id, 'name' => 'Meja A', 'capacity' => 10]);

        $primaryA = Guest::create([
            'event_id' => $event->id,
            'tenant_id' => $tenantA->id,
            'table_id' => $tableA->id,
            'name' => 'Ronald Lim',
            'adult_pax' => 1,
            'child_pax' => 0,
            'is_attended' => true,
        ]);
        Attendance::create([
            'guest_id' => $primaryA->id,
            'user_id' => $officer->id,
            'adult_count' => 1,
            'child_count' => 0,
            'scanned_at' => now(),
        ]);
        $companionA = Guest::create([
            'parent_guest_id' => $primaryA->id,
            'event_id' => $event->id,
            'tenant_id' => $tenantA->id,
            'table_id' => $tableA->id,
            'name' => 'Mei Ling',
            'phone' => '081234567890',
            'gender' => 'P',
            'notes' => 'Rekan Kantor',
            'adult_pax' => 1,
            'child_pax' => 0,
            'qr_code' => null,
            'is_attended' => false,
        ]);
        $primaryB = Guest::create([
            'event_id' => $event->id,
            'tenant_id' => $tenantB->id,
            'name' => 'Tamu Mandiri',
            'adult_pax' => 2,
            'child_pax' => 0,
            'is_attended' => false,
        ]);

        // Officer (register) tidak boleh mengakses laporan
        $this->actingAs($officer)->get('/laporan-kehadiran')->assertRedirect('/scan');

        // Admin melihat semua data & bisa filter (termasuk nama petugas scanner dari Attendance::scanner)
        $this->actingAs($admin)->get('/laporan-kehadiran')->assertOk()
            ->assertSee('Ronald Lim')
            ->assertSee($officer->name)
            ->assertSee('Pendamping dari: Ronald Lim — Rekan Kantor')
            ->assertSee('Tamu Mandiri');

        Livewire::actingAs($admin)
            ->test(AttendanceReport::class)
            ->set('guestType', 'companion')
            ->assertSee('Mei Ling')
            ->assertDontSee('Tamu Mandiri')
            ->set('guestType', 'all')
            ->set('tenantId', $tenantA->id)
            ->assertSee('Ronald Lim')
            ->assertDontSee('Tamu Mandiri')
            ->set('search', 'Mei')
            ->assertSee('Mei Ling')
            ->assertSee('Pendamping dari: Ronald Lim — Rekan Kantor')
            ->assertDontSee('Tamu Mandiri');

        // Tenant hanya melihat datanya sendiri
        $this->actingAs($tenantUser)->get('/laporan-kehadiran')->assertOk()
            ->assertSee('Ronald Lim')
            ->assertDontSee('Tamu Mandiri');
    }

    public function test_attendance_report_excel_export_includes_companion_columns_and_filters(): void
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
        $parent = Guest::create([
            'event_id' => $event->id,
            'name' => 'Ronald Lim',
            'adult_pax' => 1,
            'child_pax' => 0,
        ]);
        Guest::create([
            'parent_guest_id' => $parent->id,
            'event_id' => $event->id,
            'name' => 'Mei Ling',
            'phone' => '081234567890',
            'gender' => 'P',
            'notes' => 'Rekan Kantor',
            'adult_pax' => 1,
            'child_pax' => 0,
            'qr_code' => null,
        ]);

        $this->actingAs($admin);
        $component = Livewire::test(AttendanceReport::class)
            ->set('guestType', 'companion');

        $response = $component->instance()->exportExcel();
        $this->assertNotNull($response);

        $file = $response->getFile();
        $spreadsheet = IOFactory::load($file->getPathname());
        $sheet = $spreadsheet->getSheetByName('Guest Master List');
        $this->assertNotNull($sheet);

        $rows = $sheet->toArray();
        $headers = $rows[0];

        $this->assertContains('Jenis Tamu', $headers);
        $this->assertContains('Keterangan Pendamping', $headers);

        $jenisIdx = array_search('Jenis Tamu', $headers, true);
        $ketIdx = array_search('Keterangan Pendamping', $headers, true);
        $genderIdx = array_search('Gender', $headers, true);

        // Hanya 1 baris data (karena filter guestType = companion)
        $this->assertCount(2, $rows);
        $this->assertSame('Tamu Pendamping', $rows[1][$jenisIdx]);
        $this->assertSame('Pendamping dari: Ronald Lim — Rekan Kantor', $rows[1][$ketIdx]);
        $this->assertSame('Perempuan', $rows[1][$genderIdx]);

        @unlink($file->getPathname());
    }
}
