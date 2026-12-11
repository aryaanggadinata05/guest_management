<?php

namespace Tests\Feature;

use App\Filament\Resources\GuestResource\Pages\ListGuests;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UndoCheckInCompanionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_cancel_companion_deletes_companion_and_restores_parent_quota(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $officer = User::factory()->create(['role' => 'register', 'is_active' => true]);
        [$table, $parent, $companion] = $this->seedSplitPair($admin);

        $this->actingAs($officer)
            ->postJson('/scan/cancel-checkin', ['guest_id' => $companion->id])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('guests', ['id' => $companion->id]);
        $this->assertDatabaseMissing('attendances', ['guest_id' => $companion->id]);

        $parent->refresh();
        $this->assertSame(2, $parent->adult_pax);
        $this->assertTrue($parent->is_attended);
        $this->assertSame(1, $table->fresh()->getOccupiedSeats());

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'undo_check_in',
            'user_id' => $officer->id,
        ]);
    }

    public function test_cancel_parent_option_a_with_companions_removes_all_companions_and_restores_full_quota(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$table, $parent, $companion] = $this->seedSplitPair($admin);

        $this->actingAs($admin)
            ->postJson('/scan/cancel-checkin', [
                'guest_id' => $parent->id,
                'mode' => 'with_companions',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('guests', ['id' => $companion->id]);
        $this->assertDatabaseMissing('attendances', ['guest_id' => $parent->id]);
        $this->assertDatabaseMissing('attendances', ['guest_id' => $companion->id]);

        $parent->refresh();
        $this->assertFalse($parent->is_attended);
        $this->assertSame(2, $parent->adult_pax);
        $this->assertSame(2, $table->fresh()->getOccupiedSeats());
    }

    public function test_cancel_parent_option_b_single_keeps_companions_attended(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$table, $parent, $companion] = $this->seedSplitPair($admin);

        $this->actingAs($admin)
            ->postJson('/scan/cancel-checkin', [
                'guest_id' => $parent->id,
                'mode' => 'single',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $parent->refresh();
        $companion->refresh();

        $this->assertFalse($parent->is_attended);
        $this->assertSame(1, $parent->adult_pax);
        $this->assertDatabaseMissing('attendances', ['guest_id' => $parent->id]);

        $this->assertTrue($companion->is_attended);
        $this->assertSame(1, $companion->adult_pax);
        $this->assertDatabaseHas('attendances', ['guest_id' => $companion->id]);
        $this->assertSame(2, $table->fresh()->getOccupiedSeats());
    }

    public function test_cancel_primary_without_companions_and_manual_delete_no_double_restore(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$table, $parent, $companion] = $this->seedSplitPair($admin);

        // Hapus manual pendamping (simulasi Delete dari /guests) -> harus pulih tepat +1 (tidak double-restore)
        $companion->delete();
        $this->assertSame(2, $parent->fresh()->adult_pax);

        // Batalkan tamu utama tanpa pendamping
        $this->actingAs($admin)
            ->postJson('/scan/cancel-checkin', ['guest_id' => $parent->id])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertFalse($parent->fresh()->is_attended);
        $this->assertSame(2, $parent->fresh()->adult_pax);
    }

    public function test_rbac_forbids_tenant_and_allows_admin_and_register(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $tenant = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank BRI']);
        $tenantUser = User::factory()->create(['role' => 'tenant', 'tenant_id' => $tenant->id, 'is_active' => true]);
        [$table, $parent] = $this->seedSplitPair($admin, $tenant);

        // Tenant mendapat 403 Forbidden di endpoint backend
        $this->actingAs($tenantUser)
            ->postJson('/scan/cancel-checkin', ['guest_id' => $parent->id])
            ->assertForbidden();

        // Tenant tidak melihat aksi Batalkan Check-In di tabel /guests
        $this->actingAs($tenantUser);
        Livewire::test(ListGuests::class)
            ->assertTableActionHidden('cancel_checkin', $parent);

        // Admin melihat dan dapat mengeksekusi aksi Batalkan Check-In di tabel /guests
        $this->actingAs($admin);
        Livewire::test(ListGuests::class)
            ->assertTableActionVisible('cancel_checkin', $parent)
            ->callTableAction('cancel_checkin', $parent, data: ['mode' => 'with_companions'])
            ->assertHasNoTableActionErrors();

        $this->assertFalse($parent->fresh()->is_attended);
        $this->assertSame(2, $parent->fresh()->adult_pax);
    }

    /**
     * @return array{0: Table, 1: Guest, 2: Guest}
     */
    protected function seedSplitPair(User $admin, ?Tenant $tenant = null): array
    {
        $event = Event::create([
            'name' => 'Gala Dinner',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);
        $table = Table::create(['event_id' => $event->id, 'name' => 'VIP 2', 'capacity' => 10]);

        $parent = Guest::create([
            'event_id' => $event->id,
            'tenant_id' => $tenant?->id,
            'table_id' => $table->id,
            'name' => 'Ronald Lim',
            'adult_pax' => 1,
            'child_pax' => 0,
            'is_attended' => true,
        ]);
        Attendance::create([
            'guest_id' => $parent->id,
            'user_id' => $admin->id,
            'adult_count' => 1,
            'child_count' => 0,
            'scanned_at' => now(),
        ]);

        $companion = Guest::create([
            'parent_guest_id' => $parent->id,
            'event_id' => $event->id,
            'tenant_id' => $tenant?->id,
            'table_id' => $table->id,
            'name' => 'Raymond',
            'adult_pax' => 1,
            'child_pax' => 0,
            'qr_code' => null,
            'is_attended' => true,
        ]);
        Attendance::create([
            'guest_id' => $companion->id,
            'user_id' => $admin->id,
            'adult_count' => 1,
            'child_count' => 0,
            'scanned_at' => now(),
        ]);

        return [$table, $parent, $companion];
    }
}
