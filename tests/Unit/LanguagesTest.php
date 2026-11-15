<?php

namespace Tests\Unit;

use App\Support\Languages;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** 12 languages: lead language guessing, and every language file has every agent-app sentence. */
class LanguagesTest extends TestCase
{
    public function test_language_from_excel_text_and_state(): void
    {
        $this->assertSame('hi', Languages::find('Hindi'));
        $this->assertSame('ta', Languages::find('தமிழ்'));
        $this->assertSame('ta', Languages::forState('Tamil Nadu'));
        $this->assertSame('hi', Languages::forState('Rajasthan'));
        $this->assertCount(12, Languages::codes());
    }

    public function test_every_language_file_has_the_same_sentences(): void
    {
        $hindi = array_keys(json_decode(File::get(lang_path('hi.json')), true));

        foreach (Languages::codes() as $code) {
            if ($code === 'en') {
                continue; // English text is the key itself
            }
            $file = json_decode(File::get(lang_path("$code.json")), true);
            $this->assertIsArray($file, "lang/$code.json is not valid JSON");
            $this->assertSame([], array_values(array_diff($hindi, array_keys($file))), "lang/$code.json is missing sentences");
        }
    }
}
