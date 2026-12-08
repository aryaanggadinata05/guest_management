<?php

namespace Tests\Feature;

use App\Filament\Resources\TableResource;
use App\Models\Event;
use App\Models\Table;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TableUuidRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_table_automatically_generates_uuid_and_uses_uuid_in_manajemen_meja_route(): void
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

        $table = Table::create([
            'event_id' => $event->id,
            'name' => 'VIP 1',
            'capacity' => 10,
        ]);

        $this->assertNotEmpty($table->uuid);
        $this->assertTrue(Str::isUuid($table->uuid));
        $this->assertSame($table->uuid, $table->getRouteKey());

        $editUrl = TableResource::getUrl('edit', ['record' => $table]);
        $this->assertStringContainsString('/manajemen-meja/'.$table->uuid.'/edit', $editUrl);

        $this->actingAs($admin)
            ->get($editUrl)
            ->assertOk();

        $this->assertNotNull(TableResource::resolveRecordRouteBinding($table->uuid));
        $this->assertNull(TableResource::resolveRecordRouteBinding((string) $table->id));
    }
}
