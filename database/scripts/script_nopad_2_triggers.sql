-- TRIGGERS de db_nopad. Ejecutar DESPUÉS de script_nopad_1_tablas.sql.
-- Uno por uno: seleccionar un trigger completo (de CREATE a END;) y pulsar Ctrl+Enter.
USE db_nopad;

-- ---------------------------------------------------------------------
-- 2. VALIDACIONES DE NEGOCIO (Triggers)
-- ---------------------------------------------------------------------

-- Valida estado_rol (0 o 1)
CREATE TRIGGER trg_rol_bi
BEFORE INSERT ON t_rol
FOR EACH ROW
BEGIN
    IF NEW.estado_rol NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'estado_rol debe ser 0 o 1';
    END IF;
END;

-- Valida estado_ciudadano (0 o 1) y formato básico de correo
CREATE TRIGGER trg_ciudadano_bi
BEFORE INSERT ON t_ciudadano
FOR EACH ROW
BEGIN
    IF NEW.estado_ciudadano NOT IN (0, 1) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'estado_ciudadano debe ser 0 o 1';
    END IF;
    IF NEW.email_ciudadano NOT LIKE '%_@%_.__%' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'email_ciudadano no tiene un formato válido';
    END IF;
END;

-- Valida prioridad, estado_solicitud y fecha_cierre al insertar
CREATE TRIGGER trg_solicitud_bi
BEFORE INSERT ON t_solicitud
FOR EACH ROW
BEGIN
    IF NEW.prioridad NOT IN ('baja', 'media', 'alta') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'prioridad inválida (use baja, media o alta)';
    END IF;
    IF NEW.estado_solicitud NOT IN ('pendiente', 'en_proceso', 'atendida', 'cerrada', 'cancelada') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'estado_solicitud inválido';
    END IF;
    IF NEW.fecha_cierre IS NOT NULL AND NEW.fecha_cierre < NEW.fecha_reporte THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'fecha_cierre no puede ser anterior a fecha_reporte';
    END IF;
END;

-- Las mismas validaciones al actualizar la solicitud
CREATE TRIGGER trg_solicitud_bu
BEFORE UPDATE ON t_solicitud
FOR EACH ROW
BEGIN
    IF NEW.prioridad NOT IN ('baja', 'media', 'alta') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'prioridad inválida (use baja, media o alta)';
    END IF;
    IF NEW.estado_solicitud NOT IN ('pendiente', 'en_proceso', 'atendida', 'cerrada', 'cancelada') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'estado_solicitud inválido';
    END IF;
    IF NEW.fecha_cierre IS NOT NULL AND NEW.fecha_cierre < NEW.fecha_reporte THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'fecha_cierre no puede ser anterior a fecha_reporte';
    END IF;
END;

-- Valida fechas (límite máximo 36 horas) y estado_tramite al insertar
CREATE TRIGGER trg_tramite_bi
BEFORE INSERT ON t_tramite
FOR EACH ROW
BEGIN
    IF NEW.fecha_limite < NEW.fecha_creacion THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'fecha_limite no puede ser anterior a fecha_creacion';
    END IF;
    IF NEW.fecha_limite > DATE_ADD(NEW.fecha_creacion, INTERVAL 36 HOUR) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'fecha_limite no puede superar 36 horas desde fecha_creacion';
    END IF;
    IF NEW.estado_tramite NOT IN ('asignado', 'en_ejecucion', 'finalizado', 'cancelado') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'estado_tramite inválido';
    END IF;
END;

CREATE TRIGGER trg_tramite_bu
BEFORE UPDATE ON t_tramite
FOR EACH ROW
BEGIN
    IF NEW.fecha_limite < NEW.fecha_creacion THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'fecha_limite no puede ser anterior a fecha_creacion';
    END IF;
    IF NEW.fecha_limite > DATE_ADD(NEW.fecha_creacion, INTERVAL 36 HOUR) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'fecha_limite no puede superar 36 horas desde fecha_creacion';
    END IF;
    IF NEW.estado_tramite NOT IN ('asignado', 'en_ejecucion', 'finalizado', 'cancelado') THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'estado_tramite inválido';
    END IF;
END;

-- Valida puntuación entre 1 y 5
CREATE TRIGGER trg_calificacion_bi
BEFORE INSERT ON t_calificacion_servicio
FOR EACH ROW
BEGIN
    IF NEW.puntuacion < 1 OR NEW.puntuacion > 5 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'puntuacion debe estar entre 1 y 5';
    END IF;
END;

CREATE TRIGGER trg_calificacion_bu
BEFORE UPDATE ON t_calificacion_servicio
FOR EACH ROW
BEGIN
    IF NEW.puntuacion < 1 OR NEW.puntuacion > 5 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'puntuacion debe estar entre 1 y 5';
    END IF;
END;


