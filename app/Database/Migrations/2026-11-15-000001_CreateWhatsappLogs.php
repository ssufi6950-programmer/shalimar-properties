<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateWhatsappLogs extends Migration
{
    public static function createSql(): string
    {
        return "CREATE TABLE IF NOT EXISTS whatsapp_logs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            mobile VARCHAR(30) NULL,
            otp VARCHAR(20) NULL,
            type VARCHAR(50) NOT NULL DEFAULT 'customer_login',
            template_name VARCHAR(100) NULL,
            message TEXT NULL,
            payload LONGTEXT NULL,
            responce LONGTEXT NULL,
            response LONGTEXT NULL,
            status VARCHAR(50) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_whatsapp_mobile (mobile),
            INDEX idx_whatsapp_type (type),
            INDEX idx_whatsapp_status (status),
            INDEX idx_whatsapp_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    }

    public function up()
    {
        $this->db->query(self::createSql());
    }

    public function down()
    {
        $this->db->query("DROP TABLE IF EXISTS whatsapp_logs");
    }
}
