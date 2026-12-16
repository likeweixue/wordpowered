<?php
/**
 * 菜单模型
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Menu
{
    public static function all(): array
    {
        return Database::fetchAll('SELECT * FROM menus ORDER BY id ASC');
    }

    public static function find(int $id): ?array
    {
        return Database::fetch('SELECT * FROM menus WHERE id = ? LIMIT 1', [$id]);
    }

    public static function create(array $data): int
    {
        return Database::insert('INSERT INTO menus (name, slug, location) VALUES (?, ?, ?)', [
            $data['name'], $data['slug'], $data['location'] ?? 'primary',
        ]);
    }

    public static function update(int $id, array $data): int
    {
        $sets = [];
        $params = [];
        foreach ($data as $key => $value) {
            $sets[] = "`$key` = ?";
            $params[] = $value;
        }
        $params[] = $id;
        return Database::execute('UPDATE menus SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public static function delete(int $id): int
    {
        Database::execute('DELETE FROM menu_items WHERE menu_id = ?', [$id]);
        return Database::execute('DELETE FROM menus WHERE id = ?', [$id]);
    }

    public static function items(int $menuId): array
    {
        return Database::fetchAll(
            'SELECT * FROM menu_items WHERE menu_id = ? ORDER BY parent_id ASC, sort_order ASC, id ASC',
            [$menuId]
        );
    }

    public static function findByLocation(string $location): ?array
    {
        return Database::fetch('SELECT * FROM menus WHERE location = ? LIMIT 1', [$location]);
    }

    /** 按位置获取菜单（含层级结构），只返回当前可见的菜单项 */
    public static function byLocation(string $location): array
    {
        $menu = self::findByLocation($location);
        if ($menu === null) {
            return [];
        }
        if ($location === 'primary') {
            MenuItem::ensureSystemItems((int)$menu['id']);
        }
        $items = Database::fetchAll(
            'SELECT * FROM menu_items WHERE menu_id = ? ORDER BY sort_order ASC, id ASC',
            [$menu['id']]
        );
        return self::buildTree(MenuItem::filterVisible($items));
    }

    private static function buildTree(array $items, int $parentId = 0): array
    {
        $tree = [];
        foreach ($items as $item) {
            if ((int)$item['parent_id'] === $parentId) {
                $children = self::buildTree($items, (int)$item['id']);
                if ($children) {
                    $item['children'] = $children;
                }
                $tree[] = $item;
            }
        }
        return $tree;
    }
}
