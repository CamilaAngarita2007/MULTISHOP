<?php
require_once __DIR__ . '/utilidades.php';

/* Administración de la plataforma: solicitudes de tienda, usuarios, tiendas, PQRS de la app y registro de acciones. */
class admin
{
    private $conexion;
    private $idAdmin;

    public function __construct($idAdmin)
    {
        $this->conexion = conexionBD();
        $this->idAdmin = (int)$idAdmin;
    }

    private function registrarLog($accion, $entidad)
    {
        $this->conexion->prepare("INSERT INTO LogsAdmin (Id_admin, Accion, Entidad_Afectada, Fecha) VALUES (?, ?, ?, ?)")
            ->execute([$this->idAdmin, mb_substr($accion, 0, 200), mb_substr($entidad, 0, 200), ahora()]);
    }

    private function usuario($id)
    {
        $consulta = $this->conexion->prepare("SELECT * FROM Usuarios WHERE Id_Usuario = ?");
        $consulta->execute([$id]);
        $usuario = $consulta->fetch();
        if (!$usuario) throw new Exception("El usuario no existe.", 404);
        return $usuario;
    }

    public function resumen()
    {
        $c = fn($sql) => (int)$this->conexion->query($sql)->fetchColumn();
        return [
            'usuarios' => $c("SELECT COUNT(*) FROM Usuarios"),
            'tiendas' => $c("SELECT COUNT(*) FROM Tiendas"),
            'peticionesPendientes' => $c("SELECT COUNT(*) FROM PeticionesCreacionTienda WHERE Estado = 'Pendiente'"),
            'pqrsPendientes' => $c("SELECT COUNT(*) FROM Pqrs WHERE Estado = 'Pendiente' AND Id_Tienda IS NULL"),
            'ventas' => (float)$this->conexion->query("SELECT COALESCE(SUM(Total), 0) FROM HistorialVentas WHERE Estado = 'Finalizado'")->fetchColumn()
        ];
    }

    /* ---------- Solicitudes de tienda ---------- */

    public function peticiones()
    {
        $lista = $this->conexion->query("SELECT p.*, u.Nombre, u.Apellido, u.Correo, c.Nombre_Categoria FROM PeticionesCreacionTienda p
            JOIN Usuarios u ON u.Id_Usuario = p.Id_Usuario JOIN Categorias c ON c.Id_Categoria = p.Id_Categoria
            ORDER BY p.Estado = 'Pendiente' DESC, p.Fecha DESC")->fetchAll();
        foreach ($lista as &$p) {
            $p['documentos'] = json_decode((string)$p['DocumentosAdjuntos'], true) ?: [];
            unset($p['DocumentosAdjuntos']);
        }
        return $lista;
    }

    private function peticionPendiente($id)
    {
        $consulta = $this->conexion->prepare("SELECT * FROM PeticionesCreacionTienda WHERE Id_Peticion = ? AND Estado = 'Pendiente'");
        $consulta->execute([$id]);
        $peticion = $consulta->fetch();
        if (!$peticion) throw new Exception("La solicitud no existe o ya fue revisada.", 404);
        return $peticion;
    }

    public function aprobarPeticion($id)
    {
        $p = $this->peticionPendiente($id);
        $pdo = $this->conexion;
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE PeticionesCreacionTienda SET Estado = 'Aceptada', Rol_Asignado = 'Vendedor' WHERE Id_Peticion = ?")->execute([$id]);
        $pdo->prepare("UPDATE Usuarios SET Rol = 'Vendedor' WHERE Id_Usuario = ? AND Rol = 'Cliente'")->execute([$p['Id_Usuario']]);
        $pdo->prepare("INSERT INTO Tiendas (Id_Usuario, Nombre_Tienda, Id_Categoria, Estado, Paleta_Colores, Metodos_Pago_Habilitados, Documentos_Adjuntos)
            VALUES (?, ?, ?, 'Activa', '#8C5A3A', 'Contraentrega', ?)")->execute([$p['Id_Usuario'], $p['Nombre_Tienda_Solicitada'], $p['Id_Categoria'], $p['DocumentosAdjuntos']]);
        $pdo->commit();
        $this->registrarLog("Aprobó solicitud de tienda", "Petición #$id — {$p['Nombre_Tienda_Solicitada']}");
        notificar($this->idAdmin, $p['Id_Usuario'], "¡Tu tienda fue aprobada!",
            "Tu solicitud para crear la tienda \"{$p['Nombre_Tienda_Solicitada']}\" fue aprobada. Tu cuenta ahora tiene rol Vendedor: entra a Mi tienda para configurarla.");
    }

    public function rechazarPeticion($id)
    {
        $p = $this->peticionPendiente($id);
        $this->conexion->prepare("UPDATE PeticionesCreacionTienda SET Estado = 'Rechazada' WHERE Id_Peticion = ?")->execute([$id]);
        $this->registrarLog("Rechazó solicitud de tienda", "Petición #$id");
        notificar($this->idAdmin, $p['Id_Usuario'], "Solicitud de tienda rechazada",
            "Tu solicitud para crear la tienda \"{$p['Nombre_Tienda_Solicitada']}\" fue rechazada.");
    }

    /* ---------- Usuarios ---------- */

    public function usuarios()
    {
        $consulta = $this->conexion->prepare("SELECT Id_Usuario, Nombre, Apellido, Correo, Rol, Estado_Cuenta, Fecha_Registro, Contador_Infracciones
            FROM Usuarios WHERE Id_Usuario <> ? ORDER BY Nombre, Apellido");
        $consulta->execute([$this->idAdmin]);
        return $consulta->fetchAll();
    }

    public function detalleUsuario($id)
    {
        $u = $this->usuario($id);
        unset($u['Contraseña'], $u['Codigo_Verificacion']);
        $consulta = $this->conexion->prepare("SELECT q.*, t.Nombre_Tienda FROM Pqrs q LEFT JOIN Tiendas t ON t.Id_Tienda = q.Id_Tienda WHERE q.Id_Usuario = ? ORDER BY q.Fecha DESC");
        $consulta->execute([$id]);
        $u['pqrs'] = $consulta->fetchAll();
        $consulta = $this->conexion->prepare("SELECT Id_Tienda, Nombre_Tienda, Estado FROM Tiendas WHERE Id_Usuario = ?");
        $consulta->execute([$id]);
        $u['tienda'] = $consulta->fetch() ?: null;
        $u['esYo'] = (int)$id === $this->idAdmin;
        return $u;
    }

    public function bloquearUsuario($id, $dias, $razon)
    {
        $u = $this->usuario($id);
        if ((int)$id === $this->idAdmin || $u['Rol'] === ROL_ADMIN) {
            throw new Exception("No puedes bloquear a un administrador. Quítale primero el rol de administrador.", 409);
        }
        $dias = $dias <= 0 ? 90 : min($dias, 3650);
        $razon = $razon === '' ? "Sin motivo especificado por el administrador." : $razon;
        $fin = date('Y-m-d H:i:s', strtotime("+$dias days"));
        $this->conexion->prepare("UPDATE Usuarios SET Estado_Cuenta = 'Bloqueado', Fecha_Bloqueo_Fin = ?, Motivo_Bloqueo = ?, Contador_Infracciones = 0 WHERE Id_Usuario = ?")
            ->execute([$fin, $razon, $id]);
        $this->registrarLog("Bloqueó usuario por $dias días", "Usuario #$id — {$u['Correo']} — Motivo: $razon");
        notificar($this->idAdmin, $id, "Tu cuenta fue bloqueada", "Tu cuenta de MultiShop fue bloqueada por $dias días (hasta el " . date('d/m/Y', strtotime($fin)) . "). Motivo: $razon");
    }

    public function desbloquearUsuario($id)
    {
        $u = $this->usuario($id);
        $this->conexion->prepare("UPDATE Usuarios SET Estado_Cuenta = 'Activo', Fecha_Bloqueo_Fin = NULL, Motivo_Bloqueo = NULL, Contador_Infracciones = 0 WHERE Id_Usuario = ?")->execute([$id]);
        $this->registrarLog("Desbloqueó usuario", "Usuario #$id — {$u['Correo']}");
        notificar($this->idAdmin, $id, "Tu cuenta fue reactivada", "Tu cuenta de MultiShop fue reactivada por el administrador.");
    }

    public function cambiarAdmin($id, $hacerAdmin)
    {
        if ((int)$id === $this->idAdmin) throw new Exception("No puedes cambiar tu propio rol.", 409);
        $u = $this->usuario($id);
        if ($hacerAdmin) {
            $rol = ROL_ADMIN;
        } else {
            // Si tiene tienda propia vuelve a Vendedor; si no, a Cliente.
            $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Tiendas WHERE Id_Usuario = ?");
            $consulta->execute([$id]);
            $rol = $consulta->fetchColumn() ? ROL_VENDEDOR : ROL_CLIENTE;
        }
        $this->conexion->prepare("UPDATE Usuarios SET Rol = ? WHERE Id_Usuario = ?")->execute([$rol, $id]);
        $this->registrarLog($hacerAdmin ? "Elevó usuario a Admin" : "Quitó rol de Admin", "Usuario #$id — {$u['Correo']}");
        notificar($this->idAdmin, $id, $hacerAdmin ? "Ahora eres administrador" : "Tu rol de administrador fue removido",
            $hacerAdmin ? "Tu cuenta de MultiShop fue elevada a rol Administrador." : "Tu cuenta de MultiShop volvió a rol $rol.");
        return $hacerAdmin ? "{$u['Nombre']} ahora es administrador." : "Se quitó el rol de administrador a {$u['Nombre']}.";
    }

    /* ---------- Tiendas ---------- */

    public function tiendas()
    {
        return $this->conexion->query("SELECT t.Id_Tienda, t.Nombre_Tienda, t.Logo, t.Estado, c.Nombre_Categoria, u.Nombre, u.Apellido, u.Correo,
                (SELECT COUNT(*) FROM Productos p WHERE p.Id_Tienda = t.Id_Tienda AND p.Activo = 1) AS Productos
            FROM Tiendas t JOIN Categorias c ON c.Id_Categoria = t.Id_Categoria JOIN Usuarios u ON u.Id_Usuario = t.Id_Usuario
            ORDER BY t.Nombre_Tienda")->fetchAll();
    }

    public function detalleTienda($id)
    {
        $consulta = $this->conexion->prepare("SELECT t.*, c.Nombre_Categoria, u.Nombre, u.Apellido, u.Correo, u.Telefono FROM Tiendas t
            JOIN Categorias c ON c.Id_Categoria = t.Id_Categoria JOIN Usuarios u ON u.Id_Usuario = t.Id_Usuario WHERE t.Id_Tienda = ?");
        $consulta->execute([$id]);
        $t = $consulta->fetch();
        if (!$t) throw new Exception("La tienda no existe.", 404);
        $t['documentos'] = json_decode((string)$t['Documentos_Adjuntos'], true) ?: [];
        unset($t['Documentos_Adjuntos']);
        $consulta = $this->conexion->prepare("SELECT Id_Producto, Nombre_Producto, Precio, Stock, Imagen, Activo FROM Productos WHERE Id_Tienda = ? ORDER BY Id_Producto DESC");
        $consulta->execute([$id]);
        $t['productos'] = $consulta->fetchAll();
        $consulta = $this->conexion->prepare("SELECT q.Tipo, q.Descripcion, q.Respuesta, q.Estado, q.Fecha FROM Pqrs q WHERE q.Id_Tienda = ? ORDER BY q.Fecha DESC");
        $consulta->execute([$id]);
        $t['pqrs'] = $consulta->fetchAll();
        return $t;
    }

    public function alternarBloqueoTienda($id)
    {
        $t = $this->detalleTienda($id);
        $nuevo = $t['Estado'] === 'Activa' ? 'Bloqueada' : 'Activa';
        $this->conexion->prepare("UPDATE Tiendas SET Estado = ? WHERE Id_Tienda = ?")->execute([$nuevo, $id]);
        $this->registrarLog($nuevo === 'Bloqueada' ? "Bloqueó tienda" : "Desbloqueó tienda", "Tienda #$id — {$t['Nombre_Tienda']}");
        notificar($this->idAdmin, $t['Id_Usuario'], $nuevo === 'Bloqueada' ? "Tu tienda fue bloqueada" : "Tu tienda fue reactivada",
            $nuevo === 'Bloqueada' ? "Tu tienda \"{$t['Nombre_Tienda']}\" fue bloqueada por el administrador." : "Tu tienda \"{$t['Nombre_Tienda']}\" fue reactivada.");
        return $nuevo === 'Bloqueada' ? "Tienda bloqueada." : "Tienda reactivada.";
    }

    /* ---------- PQRS de la plataforma y registro ---------- */

    public function pqrsApp()
    {
        return $this->conexion->query("SELECT q.*, u.Nombre, u.Apellido, u.Correo FROM Pqrs q JOIN Usuarios u ON u.Id_Usuario = q.Id_Usuario
            WHERE q.Id_Tienda IS NULL ORDER BY q.Estado = 'Pendiente' DESC, q.Fecha DESC")->fetchAll();
    }

    public function responderPqrs($id, $respuesta)
    {
        if ($respuesta === '') throw new Exception("Escribe la respuesta.", 400);
        $consulta = $this->conexion->prepare("SELECT * FROM Pqrs WHERE Id_PQRS = ? AND Id_Tienda IS NULL");
        $consulta->execute([$id]);
        $pqrs = $consulta->fetch();
        if (!$pqrs) throw new Exception("La PQRS no existe.", 404);
        $this->conexion->prepare("UPDATE Pqrs SET Respuesta = ?, Estado = 'Respondida' WHERE Id_PQRS = ?")->execute([$respuesta, $id]);
        notificar($this->idAdmin, $pqrs['Id_Usuario'], "Tu PQRS fue respondida", $respuesta);
    }

    public function logs()
    {
        return $this->conexion->query("SELECT l.Accion, l.Entidad_Afectada, l.Fecha, u.Nombre, u.Apellido FROM LogsAdmin l
            JOIN Usuarios u ON u.Id_Usuario = l.Id_admin ORDER BY l.Fecha DESC LIMIT 200")->fetchAll();
    }
}
