<?php

namespace App\Services\Cudy;

/**
 * CoovaChilli-compatible UAM crypto.
 *
 * Source: CoovaChilli hotspotlogin.cgi (coova/coova-chilli).
 * Cudy Manual profile exposes the same field set as CoovaChilli (UAM Server,
 * UAM Secret, RADIUS, CoA Port 3799) — see Cudy WR emulator path
 * /cgi-bin/luci/admin/services/coovachilli and Powerlynx/WiFi SYSTEM Manual guides.
 *
 * HARDWARE STATUS: algorithms are verified against CoovaChilli reference code,
 * not yet packet-captured against AP1300 Outdoor 2.4.4.
 */
class CudyUamCrypto
{
    /**
     * CHAP response for /logon?username=&response=
     *
     * Perl reference:
     *   $newchal = md5(pack("H*", $challenge), $uamsecret);
     *   $response = md5_hex("\0", $password, $newchal);
     */
    public function chapResponse(string $challengeHex, string $password, string $uamSecret): string
    {
        $hexchal = $this->hexToBin($challengeHex);
        $newchal = md5($hexchal.$uamSecret, true);

        return md5("\0".$password.$newchal);
    }

    /**
     * PAP password encoding for /logon?username=&password=
     *
     * Perl reference (userpassword=1):
     *   XOR password with repeated newchal, hex-encode.
     */
    public function papPassword(string $challengeHex, string $password, string $uamSecret): string
    {
        $hexchal = $this->hexToBin($challengeHex);
        $newchal = md5($hexchal.$uamSecret, true);

        while (strlen($newchal) < strlen($password)) {
            $newchal .= $newchal;
        }

        $encoded = substr($password ^ $newchal, 0, strlen($password));

        return bin2hex($encoded);
    }

    /**
     * Build chilli logon URL after WaiFai has authenticated the customer.
     *
     * @param  'chap'|'pap'  $method
     */
    public function buildLogonUrl(
        string $uamIp,
        int $uamPort,
        string $username,
        string $password,
        string $challengeHex,
        string $uamSecret,
        string $method = 'chap',
        ?string $userUrl = null,
    ): string {
        $query = ['username' => $username];

        if ($method === 'pap') {
            $query['password'] = $this->papPassword($challengeHex, $password, $uamSecret);
        } else {
            $query['response'] = $this->chapResponse($challengeHex, $password, $uamSecret);
        }

        if (filled($userUrl)) {
            $query['userurl'] = $userUrl;
        }

        return 'http://'.$uamIp.':'.$uamPort.'/logon?'.http_build_query($query);
    }

    public function buildLogoffUrl(string $uamIp, int $uamPort): string
    {
        return 'http://'.$uamIp.':'.$uamPort.'/logoff';
    }

    private function hexToBin(string $hex): string
    {
        $hex = strtolower(preg_replace('/[^a-f0-9]/i', '', $hex) ?? '');

        if ($hex === '' || strlen($hex) % 2 !== 0) {
            throw new \InvalidArgumentException('Invalid CoovaChilli challenge hex.');
        }

        $bin = @hex2bin($hex);

        if ($bin === false) {
            throw new \InvalidArgumentException('Invalid CoovaChilli challenge hex.');
        }

        return $bin;
    }
}
