<?php

namespace Tests\Feature;

use App\Filament\Resources\GuestResource;
use App\Filament\Resources\GuestResource\Pages\ListGuests;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Setting;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CompanionGuestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_scenario_1_simultaneous_arrival_splits_companion_and_preserves_table_seats(): void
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
        $tenant = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank BRI']);
        $table = Table::create(['event_id' => $event->id, 'name' => 'Meja A', 'capacity' => 10]);

        $parent = Guest::create([
            'event_id' => $event->id,
            'tenant_id' => $tenant->id,
            'table_id' => $table->id,
            'name' => 'Budi Santoso',
            'adult_pax' => 2,
            'child_pax' => 0,
            'is_attended' => false,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $parent->id,
                'name' => 'Budi Santoso',
                'adult_count' => 2,
                'child_count' => 0,
                'table_id' => $table->id,
                'companion_name' => 'Andi Wijaya',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $parent->refresh();
        $this->assertSame(1, $parent->adult_pax);
        $this->assertTrue($parent->is_attended);
        $this->assertSame(1, $parent->attendance->adult_count);

        $companion = Guest::where('parent_guest_id', $parent->id)->firstOrFail();
        $this->assertSame('Andi Wijaya', $companion->name);
        $this->assertNull($companion->qr_code);
        $this->assertNull($companion->wa_sent_at);
        $this->assertSame($table->id, $companion->table_id);
        $this->assertSame($tenant->id, $companion->tenant_id);
        $this->assertSame(1, $companion->adult_pax);
        $this->assertTrue($companion->is_attended);
        $this->assertSame(1, $companion->attendance->adult_count);
        $this->assertSame($parent->qr_code, $companion->getEffectiveQrCode());

        $this->assertSame(2, $table->fresh()->getOccupiedSeats());
    }

    public function test_scenario_2_separate_arrival_allows_companion_split_or_parent_increment_and_blocks_when_full(): void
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
        $table = Table::create(['event_id' => $event->id, 'name' => 'Meja A', 'capacity' => 10]);

        $parent = Guest::create([
            'event_id' => $event->id,
            'table_id' => $table->id,
            'name' => 'Budi Santoso',
            'adult_pax' => 2,
            'child_pax' => 0,
            'is_attended' => false,
        ]);

        // 19.00: Budi datang sendiri (1 dari 2 kuota)
        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $parent->id,
                'name' => 'Budi Santoso',
                'adult_count' => 1,
                'child_count' => 0,
                'table_id' => $table->id,
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson('/scan/verify', ['qr_code' => $parent->qr_code])
            ->assertOk()
            ->assertJsonPath('quota_summary.remaining_quota', 1);

        // 19.30: Andi menyusul memakai QR Budi
        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $parent->id,
                'name' => 'Budi Santoso',
                'adult_count' => 1,
                'child_count' => 0,
                'table_id' => $table->id,
                'split_mode' => 'companion',
                'companion_name' => 'Andi Wijaya',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame(1, $parent->fresh()->adult_pax);
        $this->assertSame(2, $table->fresh()->getOccupiedSeats());

        // Guardrail: scan ulang saat kuota penuh ditolak
        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $parent->id,
                'name' => 'Budi Santoso',
                'adult_count' => 1,
                'child_count' => 0,
                'table_id' => $table->id,
                'split_mode' => 'companion',
                'companion_name' => 'Tamu Ketiga',
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_scenario_3_simultaneous_without_companion_name_keeps_single_row(): void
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
        $table = Table::create(['event_id' => $event->id, 'name' => 'Meja A', 'capacity' => 10]);

        $parent = Guest::create([
            'event_id' => $event->id,
            'table_id' => $table->id,
            'name' => 'Budi Santoso',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $parent->id,
                'name' => 'Budi Santoso',
                'adult_count' => 2,
                'child_count' => 0,
                'table_id' => $table->id,
            ])
            ->assertOk();

        $this->assertDatabaseCount('guests', 1);
        $this->assertSame(2, $parent->fresh()->attendance->adult_count);
        $this->assertSame(2, $table->fresh()->getOccupiedSeats());
    }

    public function test_walkin_companion_mode_and_parent_table_sync_and_guest_resource(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Setting::create(['app_name' => 'GITA', 'wa_gateway_api_key' => 'dummy_key']);

        $event = Event::create([
            'name' => 'Gala Dinner',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);
        $tenant = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank BRI']);
        $tableA = Table::create(['event_id' => $event->id, 'name' => 'Meja A', 'capacity' => 10]);
        $tableB = Table::create(['event_id' => $event->id, 'name' => 'Meja B', 'capacity' => 10]);

        $parent = Guest::create([
            'event_id' => $event->id,
            'tenant_id' => $tenant->id,
            'table_id' => $tableA->id,
            'name' => 'Budi Santoso',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/walk-in', [
                'event_id' => $event->id,
                'walkin_mode' => 'companion',
                'parent_guest_id' => $parent->id,
                'name' => 'Siti Pendamping',
                'adult_count' => 1,
                'child_count' => 0,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $companion = Guest::where('parent_guest_id', $parent->id)->firstOrFail();
        $this->assertSame($tableA->id, $companion->table_id);

        // Pindahkan meja Tamu Utama -> pendamping ikut pindah otomatis
        $parent->update(['table_id' => $tableB->id]);
        $this->assertSame($tableB->id, $companion->fresh()->table_id);

        // Route binding halaman edit untuk pendamping (qr_code = null) tetap berjalan
        $editUrl = GuestResource::getUrl('edit', ['record' => $companion]);
        $this->actingAs($admin)->get($editUrl)->assertOk();

        // Filter Jenis Tamu & visibilitas aksi di /guests
        $this->actingAs($admin);
        Livewire::test(ListGuests::class)
            ->filterTable('guest_type', 'companion')
            ->assertCanSeeTableRecords([$companion])
            ->assertCanNotSeeTableRecords([$parent])
            ->assertTableActionVisible('preview_qr', $companion)
            ->assertTableActionHidden('download_qr', $companion)
            ->assertTableActionHidden('send_wa_me', $companion)
            ->assertTableActionHidden('send_wa_gateway', $companion);
    }
}
