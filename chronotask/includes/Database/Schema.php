<?php
namespace ChronoTask\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Esquema das 15 tabelas do ChronoTask (dbDelta).
 * Incrementar DB_VERSION sempre que o SQL mudar: Plugin::boot() reexecuta migrate().
 */
class Schema {

    public const DB_VERSION = '1.1.0';
    public const OPTION     = 'chronotask_db_version';

    /** Nomes lógicos (sem prefixo) das tabelas, na ordem de criação. */
    public const TABLES = [
        'workspaces', 'clientes', 'pastas', 'fases', 'tarefas', 'tarefa_responsaveis',
        'subtarefas', 'dependencias', 'tags', 'tarefa_tags', 'time_logs', 'anexos',
        'comentarios', 'logs', 'login_attempts', 'notificacoes',
    ];

    /** Nome completo da tabela, ex.: Schema::table('tarefas') => wp_ct_tarefas */
    public static function table( string $name ): string {
        global $wpdb;
        return $wpdb->prefix . 'ct_' . $name;
    }

    public static function needs_migration(): bool {
        return get_option( self::OPTION ) !== self::DB_VERSION;
    }

    public static function migrate(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $p       = $wpdb->prefix . 'ct_';

        $sql = [];

        // 1. Workspaces (Agências / Unidades)
        $sql[] = "CREATE TABLE {$p}workspaces (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(150) NOT NULL,
            slug varchar(150) NOT NULL,
            logo_url varchar(255) DEFAULT NULL,
            daily_goal_minutes int(11) NOT NULL DEFAULT 480,
            weekly_goal_minutes int(11) NOT NULL DEFAULT 2400,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug)
        ) $charset;";

        // 2. Clientes
        $sql[] = "CREATE TABLE {$p}clientes (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            workspace_id bigint(20) unsigned NOT NULL,
            name varchar(150) NOT NULL,
            code varchar(16) NOT NULL,
            color_hex varchar(7) NOT NULL DEFAULT '#4648d4',
            status enum('active','archived') NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY workspace_id (workspace_id),
            KEY status (status)
        ) $charset;";

        // 3. Pastas / Projetos
        $sql[] = "CREATE TABLE {$p}pastas (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            cliente_id bigint(20) unsigned NOT NULL,
            name varchar(150) NOT NULL,
            slug varchar(150) NOT NULL,
            icon varchar(50) NOT NULL DEFAULT 'folder',
            color_hex varchar(7) NOT NULL DEFAULT '#4648d4',
            campaign_status varchar(60) DEFAULT 'Em Andamento',
            budget_minutes int(11) NOT NULL DEFAULT 0,
            is_favorite tinyint(1) NOT NULL DEFAULT 0,
            is_client_visible tinyint(1) NOT NULL DEFAULT 0,
            position int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY cliente_id (cliente_id)
        ) $charset;";

        // 4. Fases (Agrupamento estrutural para Gantt)
        $sql[] = "CREATE TABLE {$p}fases (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            pasta_id bigint(20) unsigned NOT NULL,
            name varchar(150) NOT NULL,
            position int(11) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY pasta_id (pasta_id)
        ) $charset;";

        // 5. Tarefas e Marcos (Milestones)
        $sql[] = "CREATE TABLE {$p}tarefas (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            workspace_id bigint(20) unsigned NOT NULL,
            cliente_id bigint(20) unsigned NOT NULL,
            pasta_id bigint(20) unsigned NOT NULL,
            fase_id bigint(20) unsigned DEFAULT NULL,
            code varchar(24) NOT NULL,
            title varchar(255) NOT NULL,
            description longtext DEFAULT NULL,
            guidelines text DEFAULT NULL,
            item_type enum('task','milestone') NOT NULL DEFAULT 'task',
            status enum('todo','in_progress','review','done') NOT NULL DEFAULT 'todo',
            priority enum('none','low','medium','high','urgent') NOT NULL DEFAULT 'none',
            start_date datetime DEFAULT NULL,
            due_date datetime DEFAULT NULL,
            timebox_start time DEFAULT NULL,
            timebox_end time DEFAULT NULL,
            estimated_minutes int(11) NOT NULL DEFAULT 0,
            progress_percent tinyint(3) unsigned NOT NULL DEFAULT 0,
            is_critical_path tinyint(1) NOT NULL DEFAULT 0,
            is_client_visible tinyint(1) NOT NULL DEFAULT 0,
            is_archived tinyint(1) NOT NULL DEFAULT 0,
            position int(11) NOT NULL DEFAULT 0,
            created_by bigint(20) unsigned NOT NULL,
            completed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY code (code),
            KEY pasta_status (pasta_id, status),
            KEY cliente_id (cliente_id),
            KEY due_date (due_date),
            KEY priority (priority)
        ) $charset;";

        // 6. Responsáveis pela Tarefa (Relação N:N com wp_users)
        $sql[] = "CREATE TABLE {$p}tarefa_responsaveis (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            tarefa_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            assigned_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY tarefa_user (tarefa_id, user_id),
            KEY user_id (user_id)
        ) $charset;";

        // 7. Subtarefas / Checklist de Entregáveis
        $sql[] = "CREATE TABLE {$p}subtarefas (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            tarefa_id bigint(20) unsigned NOT NULL,
            title varchar(255) NOT NULL,
            is_completed tinyint(1) NOT NULL DEFAULT 0,
            position int(11) NOT NULL DEFAULT 0,
            completed_by bigint(20) unsigned DEFAULT NULL,
            completed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY tarefa_id (tarefa_id)
        ) $charset;";

        // 8. Dependências (Bloqueios e Sequenciamento Gantt)
        $sql[] = "CREATE TABLE {$p}dependencias (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            blocker_task_id bigint(20) unsigned NOT NULL,
            blocked_task_id bigint(20) unsigned NOT NULL,
            dependency_type enum('finish_to_start','start_to_start') NOT NULL DEFAULT 'finish_to_start',
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY blocker_blocked (blocker_task_id, blocked_task_id),
            KEY blocked_task_id (blocked_task_id)
        ) $charset;";

        // 9. Tags
        $sql[] = "CREATE TABLE {$p}tags (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            workspace_id bigint(20) unsigned NOT NULL,
            name varchar(60) NOT NULL,
            color_hex varchar(7) NOT NULL DEFAULT '#4648d4',
            PRIMARY KEY  (id),
            UNIQUE KEY workspace_tag (workspace_id, name)
        ) $charset;";

        // 10. Pivô Tarefas <-> Tags
        $sql[] = "CREATE TABLE {$p}tarefa_tags (
            tarefa_id bigint(20) unsigned NOT NULL,
            tag_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (tarefa_id, tag_id),
            KEY tag_id (tag_id)
        ) $charset;";

        // 11. Rastreamento de Tempo (Sessões Live Timer e Timesheet Manual)
        $sql[] = "CREATE TABLE {$p}time_logs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            workspace_id bigint(20) unsigned NOT NULL,
            tarefa_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            description varchar(255) DEFAULT NULL,
            started_at datetime NOT NULL,
            ended_at datetime DEFAULT NULL,
            duration_seconds int(11) unsigned NOT NULL DEFAULT 0,
            is_billable tinyint(1) NOT NULL DEFAULT 1,
            hourly_rate decimal(10,2) NOT NULL DEFAULT 0.00,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY user_active (user_id, ended_at),
            KEY tarefa_id (tarefa_id),
            KEY started_at (started_at)
        ) $charset;";

        // 12. Anexos Seguros (Armazenamento externo) e Links
        $sql[] = "CREATE TABLE {$p}anexos (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            tarefa_id bigint(20) unsigned NOT NULL,
            uploaded_by bigint(20) unsigned NOT NULL,
            attachment_type enum('file','link') NOT NULL DEFAULT 'file',
            original_name varchar(255) NOT NULL,
            stored_hash varchar(128) DEFAULT NULL,
            mime_type varchar(100) DEFAULT NULL,
            file_size bigint(20) unsigned NOT NULL DEFAULT 0,
            external_url text DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY tarefa_id (tarefa_id)
        ) $charset;";

        // 13. Comentários
        $sql[] = "CREATE TABLE {$p}comentarios (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            tarefa_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            content text NOT NULL,
            mentions_json text DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY tarefa_id (tarefa_id)
        ) $charset;";

        // 14. Histórico de Auditoria (Timeline da Tarefa e Eventos Críticos)
        $sql[] = "CREATE TABLE {$p}logs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            workspace_id bigint(20) unsigned NOT NULL,
            tarefa_id bigint(20) unsigned DEFAULT NULL,
            user_id bigint(20) unsigned NOT NULL,
            action_type varchar(50) NOT NULL,
            payload_json longtext DEFAULT NULL,
            ip_hash varchar(64) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY tarefa_id (tarefa_id),
            KEY action_type (action_type)
        ) $charset;";

        // 15. Proteção Anti-Brute Force (3 falhas -> 10 min -> 60 min)
        $sql[] = "CREATE TABLE {$p}login_attempts (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            identifier_hash varchar(64) NOT NULL,
            ip_hash varchar(64) NOT NULL,
            attempts_count tinyint(3) unsigned NOT NULL DEFAULT 0,
            lock_level tinyint(1) unsigned NOT NULL DEFAULT 0,
            locked_until datetime DEFAULT NULL,
            last_attempt_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY identifier_ip (identifier_hash, ip_hash),
            KEY locked_until (locked_until)
        ) $charset;";

        // 16. Notificações (sino do header): menções, atribuições e prazos críticos
        $sql[] = "CREATE TABLE {$p}notificacoes (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            workspace_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            type varchar(20) NOT NULL,
            tarefa_id bigint(20) unsigned DEFAULT NULL,
            actor_id bigint(20) unsigned DEFAULT NULL,
            snippet varchar(255) DEFAULT NULL,
            meta_json text DEFAULT NULL,
            dedupe_key varchar(80) DEFAULT NULL,
            read_at datetime DEFAULT NULL,
            emailed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY user_dedupe (user_id, dedupe_key),
            KEY user_unread (user_id, read_at, id),
            KEY tarefa_id (tarefa_id)
        ) $charset;";

        foreach ( $sql as $query ) {
            dbDelta( $query );
        }

        update_option( self::OPTION, self::DB_VERSION );
    }

    /** Apaga todas as tabelas. Usado somente pelo uninstall.php (com flag de segurança). */
    public static function drop_all(): void {
        global $wpdb;
        foreach ( array_reverse( self::TABLES ) as $name ) {
            $wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( self::table( $name ) ) . '`' ); // phpcs:ignore WordPress.DB
        }
        delete_option( self::OPTION );
    }
}
