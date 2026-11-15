<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\TestCase;

/** Customer numbers must be cleaned the same way everywhere and never shown in full to agents. */
class PhoneTest extends TestCase
{
    public function test_it_cleans_indian_numbers(): void
    {
        $this->assertSame('9876543210', Phone::clean('+91 98765-43210'));
        $this->assertSame('9876543210', Phone::clean('919876543210'));
        $this->assertSame('9876543210', Phone::clean('09876543210'));
    }

    public function test_it_checks_valid_mobiles(): void
    {
        $this->assertTrue(Phone::isValid('9876543210'));
        $this->assertFalse(Phone::isValid('1234567890'));   // must start with 6-9
        $this->assertFalse(Phone::isValid('98765'));
    }

    public function test_it_masks_numbers_and_emails(): void
    {
        $this->assertSame('98XXXXX210', Phone::mask('9876543210'));
        $this->assertSame('ra**@gmail.com', Phone::maskEmail('ravi@gmail.com'));
        $this->assertStringNotContainsString('76543', Phone::mask('9876543210'));
    }
}
