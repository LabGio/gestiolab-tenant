<?php

namespace Tests\Feature;

use App\Models\ProcessingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\LegacyBusinessTestCase as TestCase;

class ProcessingTypeHttpTest extends TestCase
{
    use RefreshDatabase;

    private function login(): void
    {
        $this->actingAs(User::factory()->create());
    }

    public function test_processing_type_crud_routes_work(): void
    {
        $this->login();

        $index = $this->get(route('processing-types.index'));
        $index->assertOk();

        $store = $this->post(route('processing-types.store'), [
            'name' => 'Taglio Manuale',
            'code' => 'TAG_MAN',
            'is_active' => '1',
            'description' => 'Taglio lavorazione manuale',
        ]);

        $store->assertRedirect(route('processing-types.index'));

        $processingType = ProcessingType::query()->where('code', 'TAG_MAN')->first();
        $this->assertNotNull($processingType);

        $update = $this->put(route('processing-types.update', $processingType), [
            'name' => 'Taglio CNC',
            'code' => 'TAG_CNC',
            'is_active' => '0',
            'description' => 'Aggiornata',
        ]);

        $update->assertRedirect(route('processing-types.index'));

        $this->assertDatabaseHas('processing_types', [
            'id' => $processingType->id,
            'name' => 'Taglio CNC',
            'code' => 'TAG_CNC',
            'is_active' => 0,
        ]);

        $destroy = $this->delete(route('processing-types.destroy', $processingType));
        $destroy->assertRedirect(route('processing-types.index'));

        $this->assertDatabaseMissing('processing_types', [
            'id' => $processingType->id,
        ]);
    }
}
