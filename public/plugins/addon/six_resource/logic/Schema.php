<?php
namespace addon\six_resource\logic;

use think\facade\Db;

final class Schema
{
    public static function install(): void
    {
        $base='id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, note VARCHAR(255) NOT NULL DEFAULT \'\'';
        $place='room VARCHAR(100) NOT NULL';
        $asset="$base, $place, state VARCHAR(20) NOT NULL, host_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            client_id BIGINT UNSIGNED NOT NULL DEFAULT 0, owner VARCHAR(255) NOT NULL DEFAULT '', INDEX binding(host_id)";
        $ddl=[
            'room'=>"$base, name VARCHAR(100) NOT NULL UNIQUE, address VARCHAR(180) NOT NULL DEFAULT '', contact VARCHAR(100) NOT NULL DEFAULT ''",
            'cabinet'=>"$base, $place, name VARCHAR(80) NOT NULL, capacity SMALLINT UNSIGNED NOT NULL, UNIQUE KEY rack(room,name)",
            'device'=>"$asset, code VARCHAR(80) NOT NULL UNIQUE, name VARCHAR(130) NOT NULL,
                type VARCHAR(24) NOT NULL, cabinet_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                unit SMALLINT UNSIGNED NOT NULL DEFAULT 0, height SMALLINT UNSIGNED NOT NULL DEFAULT 1, INDEX rack(cabinet_id)",
            'local'=>"$asset, ip VARCHAR(45) NOT NULL UNIQUE, segment VARCHAR(60) NOT NULL DEFAULT '',
                device_id BIGINT UNSIGNED NOT NULL DEFAULT 0, vlan VARCHAR(4) NOT NULL DEFAULT '',
                INDEX location(room,segment), INDEX attached(device_id)",
            'log'=>"$base, created DATETIME NOT NULL, action VARCHAR(36) NOT NULL, kind VARCHAR(20) NOT NULL,
                resource_id BIGINT UNSIGNED NOT NULL, target VARCHAR(230) NOT NULL, operator VARCHAR(110) NOT NULL,
                owner VARCHAR(255) NOT NULL DEFAULT '', INDEX resource(kind,resource_id)"
        ];
        foreach ($ddl as $kind=>$fields) {
            $name=Catalog::table($kind)->getTable();
            Db::execute("CREATE TABLE IF NOT EXISTS $name ($fields) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        }
        $fiber=Catalog::table('fiber')->getTable();
        $cols=array_column(Db::query("SHOW COLUMNS FROM $fiber"),'Field');
        foreach (['start_device_id','end_device_id'] as $field) {
            if (!in_array($field,$cols,true)) Db::execute("ALTER TABLE $fiber ADD $field BIGINT UNSIGNED NOT NULL DEFAULT 0");
        }
        // Bring pre-1.1 locations into the independent register without rewriting old records.
        $room=Catalog::table('room')->getTable();
        foreach (['fiber','vlan'] as $kind) {
            $source=Catalog::table($kind)->getTable();
            Db::execute("INSERT IGNORE INTO $room (name) SELECT DISTINCT room FROM $source WHERE room<>''");
        }
    }
}
