<?php

namespace Tests\Unit;

use App\Models\ProcessingType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessingTypeCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_update_and_delete_processing_type(): void
    {
        $processingType = ProcessingType::create([
            'name' => 'Taglio Laser',
            'code' => 'TAGLIO_LASER',
            'is_active' => true,
            'description' => 'Taglio su misura',
        ]);

        $this->assertDatabaseHas('processing_types', [
            'id' => $processingType->id,
            'name' => 'Taglio Laser',
            'code' => 'TAGLIO_LASER',
            'is_active' => 1,
        ]);

        $processingType->update([
            'name' => 'Taglio CNC',
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('processing_types', [
            'id' => $processingType->id,
            'name' => 'Taglio CNC',
            'is_active' => 0,
        ]);

        $processingType->delete();

        $this->assertDatabaseMissing('processing_types', [
            'id' => $processingType->id,
        ]);
    }
}
