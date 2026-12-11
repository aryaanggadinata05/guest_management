<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSettings;
use App\Filament\Pages\TableMapping;
use App\Jobs\SendWelcomeWhatsAppJob;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Setting;
use App\Models\Table;
use App\Models\Tenant;
use App\Models\User;
use App\Services\WhatsAppService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class WelcomeWhatsAppAndScannerTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_scan_page_renders_single_cancel_button_and_denah_meja_link(): void
    {
        $officer = User::factory()->create(['role' => 'register', 'is_active' => true]);

        $response = $this->actingAs($officer)->get('/scan');
        $response->assertOk()->assertSee('Denah Meja');

        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, 'id="modal-undo-btn"'));

        // Pastikan tidak ada duplikat teks "Batalkan Check-In" tepat di footer modal
        $this->assertMatchesRegularExpression(
            '/id="modal-undo-btn"[^>]*>\s*Batalkan Check-In\s*<\/button>\s*<button type="button" onclick="closeModal\(\)"/s',
            $html
        );
    }

    public function test_auto_welcome_whatsapp_dispatches_for_qr_companion_and_walkin_and_replaces_placeholders(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Setting::create([
            'app_name' => 'GITA',
            'wa_gateway_provider' => 'fonnte',
            'wa_gateway_api_key' => 'secret-token',
        ]);

        $event = Event::create([
            'name' => 'Gala Dinner 2026',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'is_active' => true,
            'auto_welcome_wa' => true,
            'wa_welcome_template' => 'Halo {nama}, selamat datang di {acara} ({meja}) dari {pengundang} [{pax} pax].',
        ]);
        $tenant = Tenant::create(['user_id' => $admin->id, 'name' => 'Bank BRI']);
        $table = Table::create(['event_id' => $event->id, 'name' => 'VIP 1', 'capacity' => 10]);

        $parent = Guest::create([
            'event_id' => $event->id,
            'tenant_id' => $tenant->id,
            'table_id' => $table->id,
            'name' => 'Budi Santoso',
            'phone' => '081234567890',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        $this->actingAs($admin)
            ->postJson('/scan/submit', [
                'guest_id' => $parent->id,
                'name' => 'Budi Santoso',
                'phone' => '081234567890',
                'adult_count' => 2,
                'child_count' => 0,
                'table_id' => $table->id,
                'companion_name' => 'Andi Wijaya',
                'companion_phone' => '081299998888',
            ])
            ->assertOk();

        $companion = Guest::where('parent_guest_id', $parent->id)->firstOrFail();

        Queue::assertPushed(SendWelcomeWhatsAppJob::class, fn (SendWelcomeWhatsAppJob $job) => $job->guestId === $parent->id);
        Queue::assertPushed(SendWelcomeWhatsAppJob::class, fn (SendWelcomeWhatsAppJob $job) => $job->guestId === $companion->id);

        // Walk-In Mode 1 juga memicu SendWelcomeWhatsAppJob
        $this->actingAs($admin)
            ->postJson('/scan/walk-in', [
                'event_id' => $event->id,
                'name' => 'WalkIn Tamu',
                'phone' => '081377776666',
                'adult_count' => 1,
                'child_count' => 0,
                'table_id' => $table->id,
            ])
            ->assertOk();

        $walkInGuest = Guest::where('name', 'WalkIn Tamu')->firstOrFail();
        Queue::assertPushed(SendWelcomeWhatsAppJob::class, fn (SendWelcomeWhatsAppJob $job) => $job->guestId === $walkInGuest->id);

        // Eksekusi job dengan Http::fake() dan pastikan placeholder terganti serta wa_sent_at tidak tertimpa
        Http::fake([
            'api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);

        (new SendWelcomeWhatsAppJob($parent->id))->handle();

        Http::assertSent(function ($request) {
            return $request['target'] === '6281234567890'
                && $request['message'] === 'Halo Budi Santoso, selamat datang di Gala Dinner 2026 (VIP 1) dari Bank BRI [1 pax].';
        });

        $parent->refresh();
        $this->assertNotNull($parent->welcome_wa_sent_at);
        $this->assertNull($parent->wa_sent_at);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'welcome_wa',
            'subject_id' => $parent->id,
        ]);
    }

    public function test_auto_welcome_whatsapp_guardrails_and_failure_resilience(): void
    {
        Queue::fake();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Setting::create([
            'app_name' => 'GITA',
            'wa_gateway_provider' => 'fonnte',
            'wa_gateway_api_key' => 'secret-token',
        ]);

        $disabledEvent = Event::create([
            'name' => 'Disabled Event',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'is_active' => true,
            'auto_welcome_wa' => false,
        ]);
        $guestDisabled = Guest::create([
            'event_id' => $disabledEvent->id,
            'name' => 'Tamu Disabled',
            'phone' => '081234567890',
            'adult_pax' => 1,
            'child_pax' => 0,
        ]);

        $enabledEvent = Event::create([
            'name' => 'Enabled Event',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'is_active' => true,
            'auto_welcome_wa' => true,
        ]);
        $guestInvalidPhone = Guest::create([
            'event_id' => $enabledEvent->id,
            'name' => 'Tamu Invalid HP',
            'phone' => '12345',
            'adult_pax' => 1,
            'child_pax' => 0,
        ]);
        $guestAlreadySent = Guest::create([
            'event_id' => $enabledEvent->id,
            'name' => 'Tamu Sudah Terkirim',
            'phone' => '081234567891',
            'adult_pax' => 1,
            'child_pax' => 0,
            'welcome_wa_sent_at' => now(),
        ]);

        $this->actingAs($admin)->postJson('/scan/submit', [
            'guest_id' => $guestDisabled->id,
            'name' => 'Tamu Disabled',
            'phone' => '081234567890',
            'adult_count' => 1,
            'child_count' => 0,
        ])->assertOk();

        $this->actingAs($admin)->postJson('/scan/submit', [
            'guest_id' => $guestInvalidPhone->id,
            'name' => 'Tamu Invalid HP',
            'phone' => '12345',
            'adult_count' => 1,
            'child_count' => 0,
        ])->assertOk();

        $this->actingAs($admin)->postJson('/scan/submit', [
            'guest_id' => $guestAlreadySent->id,
            'name' => 'Tamu Sudah Terkirim',
            'phone' => '081234567891',
            'adult_count' => 1,
            'child_count' => 0,
        ])->assertOk();

        Queue::assertNotPushed(SendWelcomeWhatsAppJob::class);

        // Jika gateway gagal/error, Job tidak melempar exception dan tidak mengisi welcome_wa_sent_at
        $guestFailure = Guest::create([
            'event_id' => $enabledEvent->id,
            'name' => 'Tamu Gateway Gagal',
            'phone' => '081234567899',
            'adult_pax' => 1,
            'child_pax' => 0,
        ]);

        Http::fake([
            'api.fonnte.com/*' => Http::response(['reason' => 'Service down'], 500),
        ]);

        (new SendWelcomeWhatsAppJob($guestFailure->id))->handle();
        $this->assertNull($guestFailure->fresh()->welcome_wa_sent_at);
    }

    public function test_register_officer_can_plot_and_unassign_on_table_mapping_but_cannot_change_layout(): void
    {
        $officer = User::factory()->create(['role' => 'register', 'is_active' => true]);
        $tenantUser = User::factory()->create(['role' => 'tenant', 'is_active' => true]);

        $event = Event::create([
            'name' => 'Gala Dinner',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'is_active' => true,
        ]);
        $table = Table::create([
            'event_id' => $event->id,
            'name' => 'VIP 1',
            'capacity' => 10,
            'pos_x' => 25.0,
            'pos_y' => 30.0,
        ]);
        $guest = Guest::create([
            'event_id' => $event->id,
            'name' => 'Tamu Plotting',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        // Tenant tetap ditolak mengakses /denah-meja
        $this->actingAs($tenantUser);
        $this->assertFalse(TableMapping::canAccess());
        $this->get('/denah-meja')->assertRedirect('/');

        // Petugas register boleh mengakses /denah-meja, melihat lock badge, dan plot/keluarkan tamu
        $this->actingAs($officer);
        $this->assertTrue(TableMapping::canAccess());
        $this->get('/denah-meja')
            ->assertOk()
            ->assertSee('Mode Plotting Tamu — Tata letak meja dikunci')
            ->assertDontSee('Atur Posisi Pin');

        Livewire::test(TableMapping::class)
            ->call('openTableDrawer', $table->id)
            ->set('selectedGuestToAssign', $guest->id)
            ->call('assignGuest');

        $this->assertSame($table->id, $guest->fresh()->table_id);

        Livewire::test(TableMapping::class)
            ->call('openTableDrawer', $table->id)
            ->call('unassignGuest', $guest->id);

        $this->assertNull($guest->fresh()->table_id);

        // Petugas register mendapat 403 saat memanggil method ubah tata letak / posisi meja
        Livewire::test(TableMapping::class)
            ->call('setMode', 'position')
            ->assertStatus(403);

        Livewire::test(TableMapping::class)
            ->call('saveTablePosition', $table->id, 55.0, 60.0)
            ->assertStatus(403);

        Livewire::test(TableMapping::class)
            ->call('resetTablePosition', $table->id)
            ->assertStatus(403);

        $this->assertSame(25.0, (float) $table->fresh()->pos_x);
        $this->assertSame(30.0, (float) $table->fresh()->pos_y);
    }

    public function test_hybrid_welcome_template_priority_and_eticket_links_for_primary_and_companion(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $setting = Setting::create([
            'app_name' => 'GITA',
            'wa_message_template' => Setting::getDefaultWaTemplate(),
            'wa_welcome_template' => 'GLOBAL: {nama} | {link_tiket} | {link_eticket}',
        ]);

        // 1. Override Acara menang atas Global Setting dan Default
        $eventOverride = Event::create([
            'name' => 'Event Override',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'is_active' => true,
            'auto_welcome_wa' => true,
            'wa_welcome_template' => 'EVENT: {nama} -> {link_tiket}',
        ]);

        // 2. Acara tanpa override (atau spasi kosong) jatuh ke Global Setting
        $eventGlobalFallback = Event::create([
            'name' => 'Event Global',
            'location' => 'Medan',
            'start_date' => now()->toDateString(),
            'is_active' => true,
            'auto_welcome_wa' => true,
            'wa_welcome_template' => '   ',
        ]);

        $primary = Guest::create([
            'event_id' => $eventOverride->id,
            'name' => 'Ronald Lim',
            'adult_pax' => 2,
            'child_pax' => 0,
        ]);

        $companion = Guest::create([
            'parent_guest_id' => $primary->id,
            'event_id' => $eventOverride->id,
            'name' => 'Mei Ling',
            'adult_pax' => 1,
            'child_pax' => 0,
            'qr_code' => null,
        ]);

        $expectedTicketUrl = route('invitation.show', ['qr_code' => $primary->qr_code]);

        $this->assertSame(
            "EVENT: Ronald Lim -> {$expectedTicketUrl}",
            WhatsAppService::buildWelcomeMessage($primary->load(['event', 'table', 'tenant', 'attendance']))
        );

        // Tamu Pendamping (qr_code = NULL) memakai getEffectiveQrCode() milik induk
        $companion->update(['event_id' => $eventGlobalFallback->id]);
        $this->assertSame(
            "GLOBAL: Mei Ling | {$expectedTicketUrl} | {$expectedTicketUrl}",
            WhatsAppService::buildWelcomeMessage($companion->fresh()->load(['event', 'table', 'tenant', 'attendance', 'parentGuest']))
        );

        // 3. Jika Event dan Global Setting sama-sama kosong, jatuh ke Event::getDefaultWelcomeTemplate()
        $setting->update(['wa_welcome_template' => '']);
        $fallbackMessage = WhatsAppService::buildWelcomeMessage($companion->fresh()->load(['event', 'table', 'tenant', 'attendance', 'parentGuest']));
        $this->assertStringContainsString('Mei Ling', $fallbackMessage);
        $this->assertStringContainsString($expectedTicketUrl, $fallbackMessage);

        // Admin dapat menyimpan template Welcome Global di halaman Pengaturan
        $this->actingAs($admin);
        Livewire::test(ManageSettings::class)
            ->fillForm([
                'wa_welcome_template' => 'CUSTOM GLOBAL: {nama} ({link_tiket})',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('CUSTOM GLOBAL: {nama} ({link_tiket})', Setting::get()->wa_welcome_template);
    }
}
