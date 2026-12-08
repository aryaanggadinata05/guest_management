<?php

namespace Tests\Feature;

use App\Filament\Resources\GuestResource\Pages\ListGuests;
use App\Models\ActivityLog;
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

class OperationalImprovementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_scan_search_matches_job_type_and_tenant_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $event = Event::create([
            'name' => 'Gala Event',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);
        $tenant = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank Mandiri']);
        $guest = Guest::create([
            'event_id' => $event->id,
            'tenant_id' => $tenant->id,
            'name' => 'Yenti Lokat',
            'job_type' => 'Marketing Direktur APL Reg 1',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/search', ['event_id' => $event->id, 'keyword' => 'Direktur'])
            ->assertOk()
            ->assertJsonPath('guests.0.id', $guest->id);

        $this->actingAs($admin)
            ->postJson('/scan/search', ['event_id' => $event->id, 'keyword' => 'Mandiri'])
            ->assertOk()
            ->assertJsonPath('guests.0.id', $guest->id);
    }

    public function test_scan_submit_and_undo_check_in_record_activity_logs(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $event = Event::create([
            'name' => 'Gala Event',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);
        $guest = Guest::create([
            'event_id' => $event->id,
            'name' => 'Budi Santoso',
            'adult_pax' => 2,
            'child_pax' => 0,
            'is_attended' => false,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $guest->id,
                'name' => 'Budi Santoso',
                'adult_count' => 2,
                'child_count' => 0,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertTrue($guest->fresh()->is_attended);
        $this->assertDatabaseHas('attendances', ['guest_id' => $guest->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'check_in',
            'subject_id' => $guest->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/undo', ['guest_id' => $guest->id])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertFalse($guest->fresh()->is_attended);
        $this->assertSame(0, Attendance::where('guest_id', $guest->id)->count());
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'undo_check_in',
            'subject_id' => $guest->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_guests_table_quick_filters_for_wa_status_and_table_allocation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $event = Event::create([
            'name' => 'Gala Event',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
            'is_active' => true,
        ]);
        $table = Table::create([
            'event_id' => $event->id,
            'name' => 'VIP 1',
            'capacity' => 10,
        ]);

        $sentWithTable = Guest::create([
            'event_id' => $event->id,
            'table_id' => $table->id,
            'name' => 'Tamu Terkirim',
            'wa_sent_at' => now(),
        ]);
        $unsentNoTable = Guest::create([
            'event_id' => $event->id,
            'table_id' => null,
            'name' => 'Tamu Belum WA',
            'wa_sent_at' => null,
        ]);

        $this->actingAs($admin);

        Livewire::test(ListGuests::class)
            ->filterTable('wa_status', false)
            ->assertCanSeeTableRecords([$unsentNoTable])
            ->assertCanNotSeeTableRecords([$sentWithTable]);

        Livewire::test(ListGuests::class)
            ->filterTable('table_allocation', false)
            ->assertCanSeeTableRecords([$unsentNoTable])
            ->assertCanNotSeeTableRecords([$sentWithTable]);
    }

    public function test_activity_logs_page_is_admin_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $tenant = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank BRI']);
        $tenantUser = User::factory()->create(['role' => 'tenant', 'tenant_id' => $tenant->id, 'is_active' => true]);

        ActivityLog::record('check_in', 'Test check-in log');

        $this->actingAs($admin)
            ->get('/activity-logs')
            ->assertOk()
            ->assertSee('Test check-in log');

        $this->actingAs($tenantUser)
            ->get('/activity-logs')
            ->assertRedirect('/');
    }
}
