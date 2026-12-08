<?php
declare(strict_types=1);

/** Estructura de tablas y datos iniciales del módulo de soporte. */
function sp_schema_sql(): array
{
    $opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    return [
        "CREATE TABLE IF NOT EXISTS sp_agents (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            nombre VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            rol VARCHAR(20) NOT NULL DEFAULT 'agente',
            activo TINYINT(1) NOT NULL DEFAULT 1,
            creado_en DATETIME NOT NULL,
            UNIQUE KEY uq_agent_email (email)
        ) $opts",
        "CREATE TABLE IF NOT EXISTS sp_tickets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            asunto VARCHAR(255) NOT NULL,
            cliente_email VARCHAR(190) NOT NULL,
            cliente_nombre VARCHAR(190) NULL,
            estado VARCHAR(30) NOT NULL DEFAULT 'nuevo',
            prioridad VARCHAR(20) NOT NULL DEFAULT 'normal',
            agente_id INT UNSIGNED NULL,
            canal VARCHAR(20) NOT NULL DEFAULT 'email',
            leido TINYINT(1) NOT NULL DEFAULT 0,
            creado_en DATETIME NOT NULL,
            actualizado_en DATETIME NOT NULL,
            ultimo_msg_cliente_en DATETIME NULL,
            ultimo_msg_agente_en DATETIME NULL,
            cerrado_en DATETIME NULL,
            KEY idx_estado (estado),
            KEY idx_cliente (cliente_email),
            KEY idx_actualizado (actualizado_en)
        ) $opts",
        "CREATE TABLE IF NOT EXISTS sp_messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT UNSIGNED NOT NULL,
            tipo VARCHAR(20) NOT NULL,
            agente_id INT UNSIGNED NULL,
            de_email VARCHAR(190) NULL,
            de_nombre VARCHAR(190) NULL,
            cuerpo MEDIUMTEXT NOT NULL,
            cuerpo_original MEDIUMTEXT NULL,
            message_id VARCHAR(255) NULL,
            enviado TINYINT(1) NOT NULL DEFAULT 0,
            error_envio TEXT NULL,
            creado_en DATETIME NOT NULL,
            KEY idx_ticket (ticket_id),
            KEY idx_msgid (message_id(191)),
            CONSTRAINT fk_msg_ticket FOREIGN KEY (ticket_id) REFERENCES sp_tickets(id) ON DELETE CASCADE
        ) $opts",
        "CREATE TABLE IF NOT EXISTS sp_attachments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            message_id INT UNSIGNED NOT NULL,
            ticket_id INT UNSIGNED NOT NULL,
            nombre VARCHAR(255) NOT NULL,
            ruta VARCHAR(255) NOT NULL,
            mime VARCHAR(120) NOT NULL,
            tamano INT UNSIGNED NOT NULL DEFAULT 0,
            KEY idx_att_msg (message_id),
            CONSTRAINT fk_att_msg FOREIGN KEY (message_id) REFERENCES sp_messages(id) ON DELETE CASCADE
        ) $opts",
        "CREATE TABLE IF NOT EXISTS sp_settings (
            clave VARCHAR(80) NOT NULL PRIMARY KEY,
            valor MEDIUMTEXT NULL
        ) $opts",
        "CREATE TABLE IF NOT EXISTS sp_templates (
            clave VARCHAR(60) NOT NULL PRIMARY KEY,
            nombre VARCHAR(120) NOT NULL,
            descripcion VARCHAR(255) NOT NULL DEFAULT '',
            asunto VARCHAR(255) NOT NULL,
            cuerpo TEXT NOT NULL,
            activo TINYINT(1) NOT NULL DEFAULT 1
        ) $opts",
    ];
}

function sp_default_templates(): array
{
    return [
        [
            'ticket_abierto',
            'Ticket abierto (acuse de recibo)',
            'Se envía automáticamente al cliente cuando su correo crea un ticket nuevo.',
            'Hemos recibido su solicitud: {asunto}',
            "Hola {cliente_nombre},\n\nGracias por escribirnos. Su solicitud fue registrada con el número de ticket #{numero}.\n\nAsunto: {asunto}\n\nNuestro equipo la revisará y le responderá lo antes posible. Si necesita agregar información, simplemente responda a este correo sin cambiar el asunto.\n\nAtentamente,\n{empresa}",
            1,
        ],
        [
            'respuesta_agente',
            'Formato de respuesta del agente',
            'Envoltura que se aplica a cada respuesta escrita desde la interfaz. {mensaje} es el texto del agente.',
            'Re: {asunto}',
            "Hola {cliente_nombre},\n\n{mensaje}\n\n--\n{agente_nombre}\n{empresa}\n\nTicket #{numero} · Para responder, conteste este correo sin cambiar el asunto.",
            1,
        ],
        [
            'ticket_cerrado_inactividad',
            'Cierre por inactividad del cliente',
            'Se envía cuando el ticket lleva {dias} días en "Esperando cliente" sin respuesta y se cierra automáticamente.',
            'Su ticket #{numero} fue cerrado',
            "Hola {cliente_nombre},\n\nComo no hemos recibido respuesta en los últimos {dias} días, dimos por cerrado su ticket #{numero} ({asunto}).\n\nSi aún necesita ayuda, responda a este correo y el ticket se reabrirá automáticamente.\n\nAtentamente,\n{empresa}",
            1,
        ],
        [
            'ticket_cerrado_manual',
            'Cierre del ticket por un agente',
            'Se envía cuando un agente mueve el ticket a "Cerrado".',
            'Su ticket #{numero} fue resuelto',
            "Hola {cliente_nombre},\n\nSu ticket #{numero} ({asunto}) ha sido marcado como resuelto y cerrado.\n\nSi el problema persiste, responda a este correo y lo reabriremos.\n\nGracias por contactarnos,\n{empresa}",
            1,
        ],
    ];
}

function sp_default_settings(): array
{
    return [
        'empresa_nombre'       => 'The Experts',
        'from_name'            => 'Soporte The Experts',
        'from_email'           => '',
        'reply_to_email'       => '',
        'smtp_host'            => '',
        'smtp_port'            => '465',
        'smtp_secure'          => 'ssl',
        'smtp_user'            => '',
        'smtp_pass'            => '',
        'imap_host'            => '',
        'imap_port'            => '993',
        'imap_secure'          => 'ssl',
        'imap_user'            => '',
        'imap_pass'            => '',
        'imap_folder'          => 'INBOX',
        'autocierre_activo'    => '1',
        'autocierre_dias'      => '3',
        'reabrir_al_responder' => '1',
        'revision_web_minutos' => '5',
        'cron_token'           => bin2hex(random_bytes(16)),
        'ultima_revision'      => '',
    ];
}

/** Crea tablas e inserta datos por defecto sin sobrescribir lo existente. */
function sp_install_schema(PDO $pdo): void
{
    foreach (sp_schema_sql() as $sql) {
        $pdo->exec($sql);
    }
    $st = $pdo->prepare('INSERT IGNORE INTO sp_templates (clave, nombre, descripcion, asunto, cuerpo, activo) VALUES (?, ?, ?, ?, ?, ?)');
    foreach (sp_default_templates() as $t) {
        $st->execute($t);
    }
    $st = $pdo->prepare('INSERT IGNORE INTO sp_settings (clave, valor) VALUES (?, ?)');
    foreach (sp_default_settings() as $k => $v) {
        $st->execute([$k, $v]);
    }
}
