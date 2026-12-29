<?php
/**
 * WebAuthn / 通行密钥（Passkey）：注册与登录断言校验（ES256）
 */

declare(strict_types=1);

namespace App\Core;

class WebAuthn
{
    /** 依赖方标识：站点域名 */
    public static function rpId(): string
    {
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        return preg_replace('/:\d+$/', '', $host) ?? 'localhost';
    }

    public static function origin(): string
    {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $forwarded = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($forwarded === 'https') {
            $https = true;
        }
        return ($https ? 'https' : 'http') . '://' . (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    /** 生成挑战值（base64url） */
    public static function challenge(): string
    {
        return self::b64urlEncode(random_bytes(32));
    }

    public static function b64urlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function b64urlDecode(string $value): string
    {
        $value = strtr(trim($value), '-_', '+/');
        $pad = strlen($value) % 4;
        if ($pad > 0) {
            $value .= str_repeat('=', 4 - $pad);
        }
        return (string)base64_decode($value, true);
    }

    /**
     * 解析注册响应（attestationObject），返回凭据信息
     *
     * @return array{ok:bool,error?:string,credential_id?:string,public_key?:string,sign_count?:int}
     */
    public static function parseRegistration(string $attestationObject, string $clientDataJSON, string $expectedChallenge): array
    {
        $client = self::checkClientData($clientDataJSON, 'webauthn.create', $expectedChallenge);
        if ($client !== '') {
            return ['ok' => false, 'error' => $client];
        }
        try {
            $offset = 0;
            $att = self::cborRead(self::b64urlDecode($attestationObject), $offset);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => '注册数据解析失败。'];
        }
        if (!is_array($att) || !isset($att['authData']) || !is_string($att['authData'])) {
            return ['ok' => false, 'error' => '注册数据缺少认证信息。'];
        }
        $authData = $att['authData'];
        if (strlen($authData) < 55) {
            return ['ok' => false, 'error' => '认证信息长度不足。'];
        }
        if (!hash_equals(hash('sha256', self::rpId(), true), substr($authData, 0, 32))) {
            return ['ok' => false, 'error' => '域名校验失败。'];
        }
        $flags = ord($authData[32]);
        if (($flags & 0x40) === 0) {
            return ['ok' => false, 'error' => '设备未返回凭据公钥。'];
        }
        $signCount = unpack('N', substr($authData, 33, 4))[1];
        $credIdLen = unpack('n', substr($authData, 53, 2))[1];
        $credId = substr($authData, 55, $credIdLen);
        $cose = substr($authData, 55 + $credIdLen);
        $pem = self::pemFromCose($cose);
        if ($pem === '') {
            return ['ok' => false, 'error' => '公钥格式不受支持（仅支持 ES256 / P-256）。'];
        }
        return [
            'ok'            => true,
            'credential_id' => self::b64urlEncode($credId),
            'public_key'    => $pem,
            'sign_count'    => (int)$signCount,
        ];
    }

    /** 校验登录断言签名 */
    public static function verifyAssertion(
        string $publicKeyPem,
        string $clientDataJSON,
        string $authenticatorData,
        string $signature,
        string $expectedChallenge
    ): string {
        $client = self::checkClientData($clientDataJSON, 'webauthn.get', $expectedChallenge);
        if ($client !== '') {
            return $client;
        }
        $authData = self::b64urlDecode($authenticatorData);
        if (strlen($authData) < 37) {
            return '认证信息长度不足。';
        }
        if (!hash_equals(hash('sha256', self::rpId(), true), substr($authData, 0, 32))) {
            return '域名校验失败。';
        }
        $flags = ord($authData[32]);
        if (($flags & 0x01) === 0) {
            return '设备未确认用户在场。';
        }
        $signed = $authData . hash('sha256', self::b64urlDecode($clientDataJSON), true);
        $result = openssl_verify($signed, self::b64urlDecode($signature), $publicKeyPem, OPENSSL_ALGO_SHA256);
        if ($result !== 1) {
            return '签名校验失败。';
        }
        return '';
    }

    /** 校验 clientDataJSON：类型、挑战值、来源 */
    public static function checkClientData(string $clientDataJSON, string $type, string $expectedChallenge): string
    {
        $raw = self::b64urlDecode($clientDataJSON);
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return '客户端数据格式错误。';
        }
        if ((string)($data['type'] ?? '') !== $type) {
            return '客户端数据类型不匹配。';
        }
        if (!hash_equals($expectedChallenge, (string)($data['challenge'] ?? ''))) {
            return '挑战值已过期，请重试。';
        }
        $origin = (string)($data['origin'] ?? '');
        if ($origin !== self::origin()) {
            return '来源校验失败。';
        }
        return '';
    }

    /** COSE(ES256) → PEM */
    public static function pemFromCose(string $cose): string
    {
        try {
            $offset = 0;
            $map = self::cborRead($cose, $offset);
        } catch (\Throwable $e) {
            return '';
        }
        if (!is_array($map)) {
            return '';
        }
        $kty = $map[1] ?? null;
        $crv = $map[-1] ?? null;
        $x = $map[-2] ?? null;
        $y = $map[-3] ?? null;
        if ($kty !== 2 || $crv !== 1 || !is_string($x) || !is_string($y) || strlen($x) !== 32 || strlen($y) !== 32) {
            return '';
        }
        // SubjectPublicKeyInfo：id-ecPublicKey + prime256v1
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200')
            . "\x04" . $x . $y;
        $b64 = chunk_split(base64_encode($der), 64, "\n");
        return "-----BEGIN PUBLIC KEY-----\n" . $b64 . "-----END PUBLIC KEY-----\n";
    }

    /** 极简 CBOR 解码（注册/断言只需要 map / array / bytes / text / int） */
    private static function cborRead(string $bin, int &$offset)
    {
        $len = strlen($bin);
        if ($offset >= $len) {
            throw new \RuntimeException('cbor eof');
        }
        $initial = ord($bin[$offset]);
        $offset++;
        $major = $initial >> 5;
        $add = $initial & 0x1f;
        if ($add === 24) {
            $value = ord($bin[$offset]);
            $offset += 1;
        } elseif ($add === 25) {
            $value = unpack('n', substr($bin, $offset, 2))[1];
            $offset += 2;
        } elseif ($add === 26) {
            $value = unpack('N', substr($bin, $offset, 4))[1];
            $offset += 4;
        } elseif ($add === 27) {
            $parts = unpack('N2', substr($bin, $offset, 8));
            $value = $parts[1] * 4294967296 + $parts[2];
            $offset += 8;
        } elseif ($add === 31) {
            $value = -1;
        } else {
            $value = $add;
        }

        switch ($major) {
            case 0:
                return $value;
            case 1:
                return -1 - $value;
            case 2:
            case 3:
                if ($value < 0) {
                    throw new \RuntimeException('indefinite length unsupported');
                }
                $chunk = substr($bin, $offset, $value);
                $offset += $value;
                return $chunk;
            case 4:
                $list = [];
                for ($i = 0; $i < $value; $i++) {
                    $list[] = self::cborRead($bin, $offset);
                }
                return $list;
            case 5:
                $map = [];
                for ($i = 0; $i < $value; $i++) {
                    $key = self::cborRead($bin, $offset);
                    $map[is_int($key) ? $key : (string)$key] = self::cborRead($bin, $offset);
                }
                return $map;
            case 6:
                self::cborRead($bin, $offset);
                return self::cborRead($bin, $offset);
            default:
                return null;
        }
    }
}
