<?php

namespace Tests\Unit;

use App\Models\CompanyAddress;
use Tests\TestCase;

class CompanyAddressAttributesTest extends TestCase
{
    public function test_full_address_does_not_include_it_country(): void
    {
        $address = new CompanyAddress([
            'address' => 'Via Roma, 1',
            'address_line_2' => null,
            'postal_code' => '20121',
            'city' => 'Milano',
            'province' => 'mi',
            'country' => 'IT',
        ]);

        $full = $address->full_address;

        $this->assertStringContainsString("Via Roma, 1\n", $full);
        $this->assertStringContainsString("20121 Milano (MI)", $full);
        $this->assertStringNotContainsString("\nIT", $full);
    }

    public function test_full_address_includes_non_it_country(): void
    {
        $address = new CompanyAddress([
            'address' => '1 Infinite Loop',
            'postal_code' => '95014',
            'city' => 'Cupertino',
            'province' => 'ca',
            'country' => 'us',
        ]);

        $full = $address->full_address;

        $this->assertStringContainsString("95014 Cupertino (CA)", $full);
        $this->assertStringContainsString("\nUS", $full);
    }

    public function test_type_label_and_display_name(): void
    {
        $address = new CompanyAddress([
            'type' => 'warehouse',
            'label' => null,
        ]);

        $this->assertEquals('Magazzino', $address->type_label);
        $this->assertEquals('Magazzino', $address->display_name);

        $address->label = 'Deposito Centrale';
        $this->assertEquals('Deposito Centrale', $address->display_name);
    }

    public function test_single_line_address_format(): void
    {
        $address = new CompanyAddress([
            'address' => 'Via Test, 10',
            'address_line_2' => 'Scala B',
            'postal_code' => '00100',
            'city' => 'Roma',
            'province' => 'RM',
            'country' => 'IT',
        ]);

        $single = $address->single_line_address;

        $this->assertEquals('Via Test, 10, Scala B, 00100, Roma, (RM)', $single);
    }
}
