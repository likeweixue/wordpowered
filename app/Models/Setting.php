<?php
/**
 * 站点设置
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Setting
{
    /** 批量保存设置 */
    public static function save(array $data): void
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            }
            $exists = Database::fetch('SELECT id FROM settings WHERE `key` = ? LIMIT 1', [$key]);
            if ($exists) {
                Database::execute('UPDATE settings SET `value` = ? WHERE `key` = ?', [(string)$value, $key]);
            } else {
                Database::execute('INSERT INTO settings (`key`, `value`) VALUES (?, ?)', [$key, (string)$value]);
            }
        }
        // 通知 setting() 丢弃本次请求内的缓存
        $GLOBALS['wp_settings_dirty'] = true;
    }
}
