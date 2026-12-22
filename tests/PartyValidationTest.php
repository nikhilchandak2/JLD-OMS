<?php

namespace Tests;

use App\Models\Party;
use PHPUnit\Framework\TestCase;

class PartyValidationTest extends TestCase
{
    public function testNameIsEnoughToSaveAParty(): void
    {
        $party = new Party();
        $party->name = 'Aravalli Tiles';

        $this->assertSame([], $party->validate());
    }

    public function testInvalidGstAndEmailAreRejectedWhenPresent(): void
    {
        $party = new Party();
        $party->name = 'Aravalli Tiles';
        $party->gstNumber = 'BADGST';
        $party->email = 'not-an-email';

        $errors = $party->validate();
        $this->assertContains('Invalid GST number format', $errors);
        $this->assertContains('Invalid email format', $errors);
    }
}
