<?php
namespace App\Support;

/** Additive v1→v11 upgrade. Each DDL step is checked before execution so interrupted runs can resume. */
final class SchemaUpgrade
{
    public static function run(): void
    {
        $pdo=Database::pdo();
        if(!Database::scalar("SELECT GET_LOCK(CONCAT(DATABASE(),':schema-upgrade'),30)"))throw new \RuntimeException('Một tiến trình khác đang nâng cấp schema.');
        try {
            foreach(['upgrade-v2.json','upgrade-v3.json','upgrade-v4.json','upgrade-v5.json','upgrade-v6.json','upgrade-v7.json','upgrade-v8.json','upgrade-v9.json','upgrade-v10.json','upgrade-v11.json'] as $specFile){
            $spec=json_decode(file_get_contents(BASE_PATH.'/database/'.$specFile),true,512,JSON_THROW_ON_ERROR);
            foreach(($spec['columns']??[]) as $table=>$columns)foreach($columns as $column=>$definition){
                if(!Database::scalar('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]))$pdo->exec('ALTER TABLE `'.$table.'` ADD COLUMN '.$definition);
            }
            $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            try {foreach(($spec['tables']??[]) as $table=>$ddl){
                if(!Database::scalar('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]))$pdo->exec($ddl);
            }}finally{$pdo->exec('SET FOREIGN_KEY_CHECKS=1');}
            foreach(($spec['indexes']??[]) as $table=>$indexes)foreach($indexes as $name=>$definition){
                if(!Database::scalar('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?',[$table,$name]))$pdo->exec('ALTER TABLE `'.$table.'` ADD '.$definition);
            }
            foreach(($spec['foreign_keys']??[]) as $table=>$constraints)foreach($constraints as $name=>$definition){
                if(!Database::scalar('SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?',[$table,$name]))$pdo->exec('ALTER TABLE `'.$table.'` ADD '.$definition);
            }
            foreach(($spec['checks']??[]) as $table=>$definition){
                preg_match('/CONSTRAINT `([^`]+)`/',$definition,$match);$name=$match[1];
                if($table==='bien_dong_kho'){
                    $current=(string)Database::scalar('SELECT CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME=?',[$name]);
                    if(!str_contains($current,'hu_hong'))$pdo->exec('ALTER TABLE `'.$table.'` DROP CHECK `'.$name.'`, ADD '.$definition);
                }elseif(!Database::scalar('SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME=?',[$name]))$pdo->exec('ALTER TABLE `'.$table.'` ADD '.$definition);
            }
            foreach(($spec['drop_columns']??[]) as $table=>$columns)foreach($columns as $column){
                if(Database::scalar('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]))$pdo->exec('ALTER TABLE `'.$table.'` DROP COLUMN `'.$column.'`');
            }
            foreach(($spec['drop_tables']??[]) as $table){
                if(Database::scalar('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]))$pdo->exec('DROP TABLE `'.$table.'`');
            }
            }
            // v5: widen only; preserve every existing request and historical decision byte.
            $length=(int)Database::scalar("SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='dieu_chinh_the' AND COLUMN_NAME='ly_do'");
            if($length<1100)$pdo->exec("ALTER TABLE dieu_chinh_the MODIFY COLUMN ly_do VARCHAR(1100) COLLATE utf8mb4_unicode_ci NOT NULL");
            Database::execute('INSERT INTO spa_mutex (id) VALUES (1) ON DUPLICATE KEY UPDATE id=id');
            Database::execute('UPDATE khuyen_mai p SET so_luot_da_dung=(SELECT COUNT(*) FROM hoa_don h JOIN thanh_toan t ON t.ma_hoa_don=h.ma_hoa_don WHERE h.ma_khuyen_mai=p.ma_khuyen_mai)');
            Database::execute('UPDATE hoa_don h JOIN khuyen_mai p ON p.ma_khuyen_mai=h.ma_khuyen_mai SET h.ten_khuyen_mai_snapshot=COALESCE(h.ten_khuyen_mai_snapshot,p.ten),h.ma_khuyen_mai_snapshot=COALESCE(h.ma_khuyen_mai_snapshot,p.ma_ap_dung)');
            Database::execute("UPDATE chi_tiet_hoa_don d LEFT JOIN san_pham s ON s.ma_san_pham=d.ma_san_pham SET d.don_vi_snapshot=CASE WHEN d.loai='san_pham' THEN s.don_vi_tinh WHEN d.loai='mua_the' THEN 'Thẻ' ELSE 'Lượt' END WHERE d.don_vi_snapshot IS NULL");
            foreach(Database::schema() as $table=>$columns)foreach($columns as $column=>$expected){
                if(!Database::scalar('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?',[$table,$column]))throw new \RuntimeException('Schema chưa đầy đủ: '.$table.'.'.$column);
            }
        }finally{Database::scalar("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':schema-upgrade'))");}
    }
}
