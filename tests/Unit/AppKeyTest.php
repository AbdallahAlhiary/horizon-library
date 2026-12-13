<?php

namespace Tests\Unit;

use App\Support\AppKey;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;

class AppKeyTest extends TestCase
{
    public function test_a_laravel_key_is_kept_as_it_is(): void
    {
        $key = 'base64:'.base64_encode(random_bytes(32));

        $this->assertSame($key, AppKey::normalise($key));
    }

    public function test_a_bare_base64_key_of_32_bytes_gets_the_prefix_and_encrypts(): void
    {
        $bare = base64_encode(random_bytes(32));
        $key = (string) AppKey::normalise($bare);

        $this->assertSame('base64:'.$bare, $key);
        $encrypter = new Encrypter(base64_decode(substr($key, 7)), 'AES-256-CBC');
        $this->assertSame('secret', $encrypter->decryptString($encrypter->encryptString('secret')));
    }

    public function test_anything_else_is_left_for_the_preflight_check_to_refuse(): void
    {
        $this->assertNull(AppKey::normalise(null));
        $this->assertSame('', AppKey::normalise(''));
        $this->assertSame('not-a-key', AppKey::normalise('not-a-key'));
        $short = base64_encode(random_bytes(16));
        $this->assertSame($short, AppKey::normalise($short));
    }
}
