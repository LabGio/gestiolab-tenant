<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Ddt;
use App\Models\DdtItem;

class DdtTest extends TestCase
{
    use RefreshDatabase;

    public function test_ddt_factory_creates_items()
    {
        $ddt = Ddt::factory()->create();

        DdtItem::factory(3)->create(['ddt_id' => $ddt->id]);

        $this->assertDatabaseHas('ddts', ['id' => $ddt->id]);
        $this->assertEquals(3, $ddt->items()->count());
    }
}
