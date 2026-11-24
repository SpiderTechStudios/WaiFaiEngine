<?php

namespace Tests\Unit;

use App\Services\Cudy\CudyUamCrypto;
use PHPUnit\Framework\TestCase;

class CudyUamCryptoTest extends TestCase
{
    public function test_chap_response_matches_coova_chilli_reference_vector(): void
    {
        $crypto = new CudyUamCrypto;

        // challenge = 32 hex chars; secret + password fixed for regression.
        $challenge = '00112233445566778899aabbccddeeff';
        $secret = 'uamsecret';
        $password = 'secret';

        $hexchal = hex2bin($challenge);
        $newchal = md5($hexchal.$secret, true);
        $expected = md5("\0".$password.$newchal);

        $this->assertSame($expected, $crypto->chapResponse($challenge, $password, $secret));
    }

    public function test_build_logon_url_contains_username_and_response(): void
    {
        $crypto = new CudyUamCrypto;

        $url = $crypto->buildLogonUrl(
            uamIp: '192.168.1.10',
            uamPort: 3990,
            username: 'wfuser1',
            password: 'pass',
            challengeHex: '00112233445566778899aabbccddeeff',
            uamSecret: 'uamsecret',
            method: 'chap',
            userUrl: 'http://example.com',
        );

        $this->assertStringStartsWith('http://192.168.1.10:3990/logon?', $url);
        $this->assertStringContainsString('username=wfuser1', $url);
        $this->assertStringContainsString('response=', $url);
        $this->assertStringContainsString('userurl=', $url);
    }

    public function test_invalid_challenge_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new CudyUamCrypto)->chapResponse('zz', 'pass', 'secret');
    }
}
