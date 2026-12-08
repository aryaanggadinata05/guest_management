<?php

namespace Tests\Feature;

use App\Filament\Resources\TenantResource\Pages\CreateTenant;
use App\Filament\Resources\TenantResource\Pages\EditTenant;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TenantUniqueNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_cannot_create_tenant_with_duplicate_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);

        Tenant::create([
            'user_id' => $admin->id,
            'name' => 'Bank BRI',
            'contact_person' => 'Budi',
        ]);

        Livewire::test(CreateTenant::class)
            ->fillForm([
                'name' => 'Bank BRI',
                'contact_person' => 'Siti',
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);

        $this->assertDatabaseCount('tenants', 1);
    }

    public function test_can_edit_tenant_keeping_its_own_name_but_not_duplicate_another(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);

        $tenantA = Tenant::create([
            'user_id' => $admin->id,
            'name' => 'Bank BRI',
        ]);

        $tenantB = Tenant::create([
            'user_id' => $admin->id,
            'name' => 'Bank Mandiri',
        ]);

        Livewire::test(EditTenant::class, ['record' => $tenantA->getRouteKey()])
            ->fillForm([
                'name' => 'Bank BRI',
                'contact_person' => 'Updated Contact',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(EditTenant::class, ['record' => $tenantA->getRouteKey()])
            ->fillForm([
                'name' => 'Bank Mandiri',
            ])
            ->call('save')
            ->assertHasFormErrors(['name' => 'unique']);

        $this->assertSame('Bank BRI', $tenantA->fresh()->name);
        $this->assertSame('Bank Mandiri', $tenantB->fresh()->name);
    }
}
