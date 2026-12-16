<?php
namespace addon\six_resource\logic;

final class Vault
{
    private static function key(): string
    {
        $key=getenv('SIX_RESOURCE_KEY');
        if (!$key) {
            if (!defined('AUTHCODE') || !AUTHCODE) throw new \RuntimeException('站点密钥未配置');
            $key=AUTHCODE;
        }
        return hash_hkdf('sha256',$key,32,'six_resource/config/v1');
    }

    public static function seal(array $cfg): string
    {
        $iv=random_bytes(12);
        $cipher=openssl_encrypt(json_encode($cfg,JSON_THROW_ON_ERROR),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$iv,$tag);
        if ($cipher===false) throw new \RuntimeException('加密失败');
        return base64_encode($iv.$tag.$cipher);
    }

    public static function open(string $value): array
    {
        $raw=base64_decode($value,true);
        if ($raw===false || strlen($raw)<29) throw new \RuntimeException('配置已损坏');
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
        if ($plain===false) throw new \InvalidArgumentException('无法解密同步配置，请核对站点密钥');
        return json_decode($plain,true,16,JSON_THROW_ON_ERROR);
    }
}
