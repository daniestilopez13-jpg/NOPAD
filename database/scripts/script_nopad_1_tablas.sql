-- =====================================================================
-- ARCHIVO  : script_nopad.sql  (versión ajustada a métodos y reglas)
-- PROYECTO : Nopad - Gestión de Residuos (Chapinero)
-- MOTOR    : MySQL
-- Ejecutar COMPLETO (DBeaver: Alt+X), porque contiene triggers.
-- OJO: la primera línea BORRA db_nopad y la vuelve a crear.
-- =====================================================================

DROP DATABASE IF EXISTS db_nopad;

CREATE DATABASE db_nopad
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE db_nopad;

-- ---------------------------------------------------------------------
-- 1. TABLAS (orden: tablas padre -> tablas hijas)
-- ---------------------------------------------------------------------

-- 1.1 Roles del sistema (1 = activo, 0 = inactivo)
CREATE TABLE t_rol (
    id_rol          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre_rol      VARCHAR(50)  NOT NULL,
    descripcion_rol VARCHAR(200) NULL,
    estado_rol      TINYINT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT pk_rol        PRIMARY KEY (id_rol),
    CONSTRAINT uq_rol_nombre UNIQUE (nombre_rol)
);

-- 1.2 Ciudadanos (hash bcrypt en contrasena_ciudadano)
CREATE TABLE t_ciudadano (
    id_ciudadano         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_rol               INT UNSIGNED NOT NULL,
    nombre_ciudadano     VARCHAR(80)  NOT NULL,
    apellido_ciudadano   VARCHAR(80)  NOT NULL,
    telefono_ciudadano   VARCHAR(20)  NULL,
    email_ciudadano      VARCHAR(120) NOT NULL,
    contrasena_ciudadano VARCHAR(255) NOT NULL,
    estado_ciudadano     TINYINT UNSIGNED NOT NULL DEFAULT 1,
    fecha_registro       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT pk_ciudadano       PRIMARY KEY (id_ciudadano),
    CONSTRAINT uq_ciudadano_email UNIQUE (email_ciudadano),
    CONSTRAINT fk_ciudadano_rol   FOREIGN KEY (id_rol)
        REFERENCES t_rol (id_rol)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- 1.3 Tipos de residuo (solo dos: Ordinarios y Especiales)
CREATE TABLE t_residuo (
    id_tipo_residuo     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre_tipo_residuo VARCHAR(80)  NOT NULL,
    descripcion         VARCHAR(255) NULL,
    CONSTRAINT pk_residuo        PRIMARY KEY (id_tipo_residuo),
    CONSTRAINT uq_residuo_nombre UNIQUE (nombre_tipo_residuo)
);

-- 1.4 Empresas recolectoras (por defecto PromoAmbiental y AguasdeBogota)
CREATE TABLE t_empresas_recolectoras (
    id_empresas     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_tipo_residuo INT UNSIGNED NOT NULL,
    nombre          VARCHAR(120) NOT NULL,
    telefono        VARCHAR(20)  NULL,
    correo          VARCHAR(120) NULL,
    nit             VARCHAR(20)  NOT NULL,
    CONSTRAINT pk_empresas         PRIMARY KEY (id_empresas),
    CONSTRAINT uq_empresas_nit     UNIQUE (nit),
    CONSTRAINT fk_empresas_residuo FOREIGN KEY (id_tipo_residuo)
        REFERENCES t_residuo (id_tipo_residuo)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- 1.5 Solicitudes de recolección (descripcion máx. 250)
CREATE TABLE t_solicitud (
    id_solicitud     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_ciudadano     INT UNSIGNED NOT NULL,
    id_residuo       INT UNSIGNED NOT NULL,
    fecha_reporte    DATE         NOT NULL,
    direccion        VARCHAR(150) NOT NULL,
    hora_reporte     TIME         NOT NULL,
    descripcion      VARCHAR(250) NULL,
    upz              VARCHAR(60)  NULL,
    fecha_cierre     DATE         NULL,
    prioridad        VARCHAR(10)  NOT NULL DEFAULT 'media',     -- baja | media | alta
    estado_solicitud VARCHAR(15)  NOT NULL DEFAULT 'pendiente', -- pendiente | en_proceso | atendida | cerrada | cancelada
    CONSTRAINT pk_solicitud           PRIMARY KEY (id_solicitud),
    CONSTRAINT fk_solicitud_ciudadano FOREIGN KEY (id_ciudadano)
        REFERENCES t_ciudadano (id_ciudadano)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_solicitud_residuo   FOREIGN KEY (id_residuo)
        REFERENCES t_residuo (id_tipo_residuo)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- 1.6 Trámites asignados a empresas
--     fecha_creacion y fecha_limite son DATETIME porque el plazo máximo es de 36 horas.
CREATE TABLE t_tramite (
    id_tramite     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_solicitud   INT UNSIGNED NOT NULL,
    id_empresas    INT UNSIGNED NOT NULL,
    observaciones  VARCHAR(500) NULL,
    fecha_creacion DATETIME     NOT NULL,
    fecha_limite   DATETIME     NOT NULL,
    estado_tramite VARCHAR(15)  NOT NULL DEFAULT 'asignado', -- asignado | en_ejecucion | finalizado | cancelado
    CONSTRAINT pk_tramite           PRIMARY KEY (id_tramite),
    CONSTRAINT fk_tramite_solicitud FOREIGN KEY (id_solicitud)
        REFERENCES t_solicitud (id_solicitud)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_tramite_empresa   FOREIGN KEY (id_empresas)
        REFERENCES t_empresas_recolectoras (id_empresas)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- 1.7 Evidencias adjuntadas por el ciudadano (antes t_evidencias)
CREATE TABLE t_evidencias_ciudadano (
    id_evidencias   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_solicitud    INT UNSIGNED NOT NULL,
    tipo_archivo    VARCHAR(20)  NOT NULL,
    fecha_evidencia DATE         NOT NULL,
    ruta_archivo    VARCHAR(255) NOT NULL,
    CONSTRAINT pk_evidencias_ciudadano PRIMARY KEY (id_evidencias),
    CONSTRAINT fk_evc_solicitud        FOREIGN KEY (id_solicitud)
        REFERENCES t_solicitud (id_solicitud)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

-- 1.8 Calificación del servicio (una por solicitud)
CREATE TABLE t_calificacion_servicio (
    id_calificacion    INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    id_solicitud       INT UNSIGNED     NOT NULL,
    puntuacion         TINYINT UNSIGNED NOT NULL, -- 1 a 5
    comentario         VARCHAR(300)     NULL,
    fecha_calificacion DATE             NOT NULL,
    CONSTRAINT pk_calificacion           PRIMARY KEY (id_calificacion),
    CONSTRAINT uq_calificacion_solicitud UNIQUE (id_solicitud),
    CONSTRAINT fk_calificacion_solicitud FOREIGN KEY (id_solicitud)
        REFERENCES t_solicitud (id_solicitud)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- 1.9 Evidencias cargadas por la empresa en el trámite (descripcion máx. 250)
CREATE TABLE t_evidencias_tramite (
    id_evidencia_tramite INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_tramite           INT UNSIGNED NOT NULL,
    tipo_archivo         VARCHAR(20)  NOT NULL,
    ruta_archivo         VARCHAR(255) NOT NULL,
    fecha_evidencia      DATE         NOT NULL,
    descripcion          VARCHAR(250) NULL,
    CONSTRAINT pk_evidencias_tramite PRIMARY KEY (id_evidencia_tramite),
    CONSTRAINT fk_evt_tramite        FOREIGN KEY (id_tramite)
        REFERENCES t_tramite (id_tramite)
        ON UPDATE CASCADE
        ON DELETE CASCADE
);

-- ---------------------------------------------------------------------
-- 3. DATOS DE PRUEBA FICTICIOS (orden: padre -> hijo)
-- ---------------------------------------------------------------------

INSERT INTO t_rol (nombre_rol, descripcion_rol) VALUES
    ('ciudadano',     'Reporta residuos y hace seguimiento'),
    ('gestor',        'Revisa y asigna las solicitudes'),
    ('administrador', 'Administra el sistema'),
    ('operativo',     'Personal que atiende los casos en campo');

INSERT INTO t_ciudadano (
    id_rol, nombre_ciudadano, apellido_ciudadano, telefono_ciudadano,
    email_ciudadano, contrasena_ciudadano
) VALUES
    (1, 'Laura',  'Pérez Prueba', '+57 300 000 0001', 'laura.prueba@ejemplo.com',  '$2y$12$4sdVWXub4yAHRBQbJAIAreudxwVg1p7oHxAZ5fN51CPPAhOx7NsHa'),
    (1, 'Camilo', 'Gómez Prueba', '0310000002',       'camilo.prueba@ejemplo.com', '$2y$12$Ye7yw4erzltcidj2m0yaU.fRI1Kjixnk5W0PlS.mTCrI29vi4u/i2'),
    (1, 'Marta',  'Rojas Prueba', '+57 300 000 0003', 'mafe.prueba@ejemplo.com',   '$2y$12$uWE1.l9DGVs.zd6TRJhwhOMFUIczEfj2ZtE2Ud0dX0VOyCiIZAFN6');

-- id 1 = Ordinarios, id 2 = Especiales
INSERT INTO t_residuo (nombre_tipo_residuo, descripcion) VALUES
    ('Ordinarios', 'Residuos domésticos y de aseo corriente: orgánicos y aprovechables'),
    ('Especiales', 'Escombros, voluminosos y otros residuos que requieren manejo especial');

-- id 1 = PromoAmbiental (Ordinarios), id 2 = AguasdeBogota (Especiales)
INSERT INTO t_empresas_recolectoras (id_tipo_residuo, nombre, telefono, correo, nit) VALUES
    (1, 'PromoAmbiental', '6010000001', 'contacto@promoambiental.ejemplo', '900000001-1'),
    (2, 'AguasdeBogota',  '6010000002', 'contacto@aguasdebogota.ejemplo',  '900000002-2');

INSERT INTO t_solicitud (
    id_ciudadano, id_residuo, fecha_reporte, direccion, hora_reporte,
    descripcion, upz, fecha_cierre, prioridad, estado_solicitud
) VALUES
    (1, 2, '2026-10-01', 'Calle 60 # 5-10 (ficticia)',    '08:30:00', 'Montón de escombros en la esquina', 'Chapinero',         '2026-10-02', 'alta',  'cerrada'),
    (2, 2, '2026-10-03', 'Carrera 13 # 53-20 (ficticia)', '15:10:00', 'Colchón abandonado en el andén',    'El Refugio',        NULL,         'media', 'en_proceso'),
    (3, 1, '2026-10-06', 'Calle 72 # 9-15 (ficticia)',    '09:00:00', 'Restos de poda sin recoger',        'Chicó Lago',        NULL,         'baja',  'pendiente');

INSERT INTO t_tramite (
    id_solicitud, id_empresas, observaciones,
    fecha_creacion, fecha_limite, estado_tramite
) VALUES
    (1, 2, 'Recolección programada',         '2026-10-01 10:00:00', '2026-10-02 22:00:00', 'finalizado'),
    (2, 2, 'Se asignó vehículo para mueble', '2026-10-03 17:00:00', '2026-10-05 05:00:00', 'en_ejecucion');

INSERT INTO t_evidencias_ciudadano (id_solicitud, tipo_archivo, fecha_evidencia, ruta_archivo) VALUES
    (1, 'imagen', '2026-10-01', '/evidencias/ciudadano/sol1_antes.jpg'),
    (2, 'imagen', '2026-10-03', '/evidencias/ciudadano/sol2_antes.jpg'),
    (3, 'imagen', '2026-10-06', '/evidencias/ciudadano/sol3_poda.jpg');

INSERT INTO t_evidencias_tramite (
    id_tramite, tipo_archivo, ruta_archivo, fecha_evidencia, descripcion
) VALUES
    (1, 'imagen', '/evidencias/tramite/tramite1_despues.jpg', '2026-10-02', 'Zona limpia tras la recolección');

INSERT INTO t_calificacion_servicio (
    id_solicitud, puntuacion, comentario, fecha_calificacion
) VALUES
    (1, 5, 'Atención rápida', '2026-10-03');

-- ---------------------------------------------------------------------
-- 4. VISTAS
-- ---------------------------------------------------------------------

CREATE OR REPLACE VIEW v_solicitudes_detalle AS
SELECT
    s.id_solicitud,
    CONCAT(c.nombre_ciudadano, ' ', c.apellido_ciudadano) AS ciudadano,
    r.nombre_tipo_residuo AS tipo_residuo,
    s.direccion,
    s.upz,
    s.prioridad,
    s.estado_solicitud,
    s.fecha_reporte
FROM t_solicitud s
JOIN t_ciudadano c ON c.id_ciudadano    = s.id_ciudadano
JOIN t_residuo   r ON r.id_tipo_residuo = s.id_residuo;

CREATE OR REPLACE VIEW v_tramites_empresa AS
SELECT
    t.id_tramite,
    t.id_solicitud,
    e.nombre AS empresa,
    t.estado_tramite,
    t.fecha_creacion,
    t.fecha_limite
FROM t_tramite t
JOIN t_empresas_recolectoras e ON e.id_empresas = t.id_empresas;

CREATE OR REPLACE VIEW v_calificacion_por_residuo AS
SELECT
    r.nombre_tipo_residuo AS tipo_residuo,
    COUNT(k.id_calificacion) AS total_calificaciones,
    ROUND(AVG(k.puntuacion), 2) AS promedio
FROM t_residuo r
JOIN t_solicitud             s ON s.id_residuo   = r.id_tipo_residuo
JOIN t_calificacion_servicio k ON k.id_solicitud = s.id_solicitud
GROUP BY r.nombre_tipo_residuo;

-- ---------------------------------------------------------------------
-- 5. CONSULTAS DE COMPROBACIÓN
-- ---------------------------------------------------------------------

SELECT * FROM v_solicitudes_detalle;
SELECT * FROM v_tramites_empresa;
SELECT * FROM v_calificacion_por_residuo;

SELECT
    c.email_ciudadano,
    r.nombre_rol,
    LEFT(c.contrasena_ciudadano, 7) AS inicio_hash,
    LENGTH(c.contrasena_ciudadano)  AS largo
FROM t_ciudadano c
JOIN t_rol r ON r.id_rol = c.id_rol;
