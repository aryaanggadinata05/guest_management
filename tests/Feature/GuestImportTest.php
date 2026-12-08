<?php

namespace Tests\Feature;

use App\Filament\Imports\GuestImporter;
use App\Models\Event;
use App\Models\Guest;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_importer_normalizes_gender_variants(): void
    {
        $this->assertEquals('L', GuestImporter::normalizeGender('L'));
        $this->assertEquals('L', GuestImporter::normalizeGender('Laki-laki'));
        $this->assertEquals('L', GuestImporter::normalizeGender('pria'));
        $this->assertEquals('L', GuestImporter::normalizeGender('Male'));

        $this->assertEquals('P', GuestImporter::normalizeGender('P'));
        $this->assertEquals('P', GuestImporter::normalizeGender('Perempuan'));
        $this->assertEquals('P', GuestImporter::normalizeGender('Wanita'));
        $this->assertEquals('P', GuestImporter::normalizeGender('female'));

        $this->assertNull(GuestImporter::normalizeGender(''));
        $this->assertNull(GuestImporter::normalizeGender(null));
    }

    public function test_guest_importer_columns_define_examples_for_template_download(): void
    {
        $columns = GuestImporter::getColumns();

        $this->assertCount(6, $columns);
        foreach ($columns as $column) {
            $this->assertNotEmpty($column->getExamples(), "Column {$column->getName()} should define an example value.");
        }
    }

    public function test_guest_importer_imports_rows_with_full_gender_names_and_empty_phone(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $event = Event::create([
            'name' => 'Signature In Style',
            'location' => 'Ballroom',
            'start_date' => '2026-12-02',
            'is_active' => true,
        ]);
        $tenant = Tenant::create(['name' => 'Bank BRI']);
        $event->tenants()->attach($tenant->id, ['quota' => 20]);

        $import = Import::create([
            'user_id' => $admin->id,
            'file_name' => 'tamu.csv',
            'file_path' => 'tamu.csv',
            'importer' => GuestImporter::class,
            'total_rows' => 2,
        ]);

        $columnMap = [
            'name' => 'name',
            'phone' => 'phone',
            'gender' => 'gender',
            'job_type' => 'job_type',
            'adult_pax' => 'adult_pax',
            'child_pax' => 'child_pax',
        ];

        $options = [
            'event_id' => $event->id,
            'tenant_id' => $tenant->id,
            'default_adult_pax' => 2,
            'default_child_pax' => 0,
        ];

        $importer = new GuestImporter($import, $columnMap, $options);

        $importer([
            'name' => 'Irwan',
            'phone' => '',
            'gender' => 'Laki-laki',
            'job_type' => '',
            'adult_pax' => '1',
            'child_pax' => '0',
        ]);

        $importer([
            'name' => 'Siti',
            'phone' => '08123456789',
            'gender' => 'Perempuan',
            'job_type' => 'Direktur',
            'adult_pax' => '',
            'child_pax' => '',
        ]);

        $irwan = Guest::where('name', 'Irwan')->first();
        $this->assertNotNull($irwan);
        $this->assertEquals('L', $irwan->gender);
        $this->assertNull($irwan->phone);
        $this->assertEquals(1, $irwan->adult_pax);
        $this->assertEquals(0, $irwan->child_pax);

        $siti = Guest::where('name', 'Siti')->first();
        $this->assertNotNull($siti);
        $this->assertEquals('P', $siti->gender);
        $this->assertEquals('08123456789', $siti->phone);
        $this->assertEquals(2, $siti->adult_pax);
        $this->assertEquals(0, $siti->child_pax);
    }
}
