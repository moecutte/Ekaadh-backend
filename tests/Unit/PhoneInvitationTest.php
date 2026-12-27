<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneInvitationTest extends TestCase
{
    public function test_local_somali_invitation_numbers_stay_plus_252(): void
    {
        $this->assertSame('+252634584528', Phone::normalizeInvite('0634584528'));
        $this->assertSame('+252634085945', Phone::normalizeInvite('634085945'));
        $this->assertSame('+252634007708', Phone::normalizeInvite('+252 63 4007708'));
        $this->assertTrue(Phone::isSomali('0634584528'));
        $this->assertSame('252634584528', Phone::whatsappDigits('0634584528'));
    }

    public function test_international_invitation_numbers_keep_their_country_code(): void
    {
        $this->assertSame('+251933511964', Phone::normalizeInvite('+251 93 351 1964'));
        $this->assertSame('+905541871482', Phone::normalizeInvite('+90 554 187 14 82'));
        $this->assertSame('+16134994929', Phone::normalizeInvite('+1 (613) 499-4929'));
        $this->assertSame('+251933511964', Phone::normalizeInvite('00251933511964'));
        $this->assertFalse(Phone::isSomali('+251933511964'));
        $this->assertSame('251933511964', Phone::whatsappDigits('+251933511964'));
        $this->assertSame('905541871482', Phone::whatsappDigits('+905541871482'));
        $this->assertSame('16134994929', Phone::whatsappDigits('+16134994929'));
    }

    public function test_checkout_normalize_still_forces_somali_country_code(): void
    {
        $this->assertSame('+252251933511964', Phone::normalize('+251933511964'));
        $this->assertSame('252634584528', Phone::internationalDigits('0634584528'));
    }

    public function test_international_variants_match_the_stored_invitation_phone(): void
    {
        $this->assertTrue(Phone::matches('+251933511964', '+251 93 351 1964'));
        $this->assertContains('+251933511964', Phone::variants('+251933511964'));
        $this->assertFalse(Phone::matches('+251933511964', '0634584528'));
    }
}
