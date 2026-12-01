<?php
require_once __DIR__ . '/utilidades.php';

class usuario
{
    private $conexion;

    public function __construct()
    {
        $this->conexion = conexionBD();
    }

    public function buscarPorCorreo($correo)
    {
        $consulta = $this->conexion->prepare("SELECT * FROM Usuarios WHERE Correo = ?");
        $consulta->execute([$correo]);
        return $consulta->fetch();
    }

    public function buscarPorId($id)
    {
        $consulta = $this->conexion->prepare("SELECT * FROM Usuarios WHERE Id_Usuario = ?");
        $consulta->execute([$id]);
        return $consulta->fetch();
    }

    public function registrar($datos)
    {
        $sql = "INSERT INTO Usuarios (Nombre, Apellido, Correo, Telefono, Direccion_Envio, Contraseña, Rol, Estado_Cuenta, Fecha_Registro, Tipo_Login, Correo_Verificado)
                VALUES (:nombre, :apellido, :correo, :telefono, :direccion, :contrasena, 'Cliente', 'Activo', :fecha, 'Tradicional', 1)";
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute([
            ':nombre' => $datos['nombre'],
            ':apellido' => $datos['apellido'],
            ':correo' => $datos['correo'],
            ':telefono' => $datos['telefono'],
            ':direccion' => $datos['direccion'],
            ':contrasena' => password_hash($datos['contrasena'], PASSWORD_DEFAULT),
            ':fecha' => ahora()
        ]);
        return (int)$this->conexion->lastInsertId();
    }

    /* Login con pausa de 15 minutos tras 5 intentos fallidos y bloqueo temporal hecho por el administrador. */
    public function iniciarSesion($correo, $contrasena)
    {
        $usuario = $this->buscarPorCorreo($correo);

        if ($usuario && $usuario['Login_Bloqueado_Hasta'] && strtotime($usuario['Login_Bloqueado_Hasta']) > time()) {
            $minutos = (int)ceil((strtotime($usuario['Login_Bloqueado_Hasta']) - time()) / 60);
            throw new Exception("Demasiados intentos fallidos. Por seguridad, espera $minutos minuto(s) e inténtalo de nuevo.", 429);
        }

        $correcta = $usuario && $usuario['Tipo_Login'] === 'Tradicional' && verificarContrasena($contrasena, $usuario['Contraseña']);
        if (!$correcta) {
            if ($usuario) {
                $fallidos = (int)$usuario['Login_Fallidos'] + 1;
                $hasta = null;
                if ($fallidos >= 5) {
                    $fallidos = 0;
                    $hasta = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                }
                $this->conexion->prepare("UPDATE Usuarios SET Login_Fallidos = ?, Login_Bloqueado_Hasta = ? WHERE Id_Usuario = ?")
                    ->execute([$fallidos, $hasta, $usuario['Id_Usuario']]);
            }
            throw new Exception("Correo o contraseña incorrectos.", 401);
        }

        if ($usuario['Estado_Cuenta'] === 'Bloqueado') {
            if ($usuario['Fecha_Bloqueo_Fin'] && strtotime($usuario['Fecha_Bloqueo_Fin']) <= time()) {
                // El bloqueo ya venció: la cuenta se reactiva sola.
                $this->conexion->prepare("UPDATE Usuarios SET Estado_Cuenta = 'Activo', Fecha_Bloqueo_Fin = NULL, Motivo_Bloqueo = NULL WHERE Id_Usuario = ?")
                    ->execute([$usuario['Id_Usuario']]);
            } else {
                $hasta = $usuario['Fecha_Bloqueo_Fin'] ? " hasta el " . date('d/m/Y', strtotime($usuario['Fecha_Bloqueo_Fin'])) : "";
                $motivo = $usuario['Motivo_Bloqueo'] ? " Motivo: " . $usuario['Motivo_Bloqueo'] : "";
                throw new Exception("Tu cuenta está bloqueada$hasta.$motivo", 403);
            }
        }

        // Las contraseñas heredadas de ASP.NET se cambian al formato de PHP en el primer ingreso.
        $nuevoHash = str_starts_with($usuario['Contraseña'], '$2y$') ? $usuario['Contraseña'] : password_hash($contrasena, PASSWORD_DEFAULT);
        $this->conexion->prepare("UPDATE Usuarios SET Login_Fallidos = 0, Login_Bloqueado_Hasta = NULL, Ultimo_Login = ?, Contraseña = ? WHERE Id_Usuario = ?")
            ->execute([ahora(), $nuevoHash, $usuario['Id_Usuario']]);

        session_regenerate_id(true);
        $_SESSION = [];
        $this->guardarEnSesion($usuario);
        return $_SESSION['usuario'];
    }

    public function guardarEnSesion($usuario)
    {
        $_SESSION['usuario'] = [
            'id' => (int)$usuario['Id_Usuario'],
            'nombre' => $usuario['Nombre'],
            'apellido' => $usuario['Apellido'],
            'correo' => $usuario['Correo'],
            'rol' => $usuario['Rol'],
            'foto' => $usuario['Foto_Perfil']
        ];
    }

    /* Datos de la barra superior: quién es, contadores del carrito, chat y bandeja, y su tienda si es vendedor. */
    public function resumenSesion($idUsuario)
    {
        $usuario = $this->buscarPorId($idUsuario);
        if (!$usuario) {
            return null;
        }
        $this->guardarEnSesion($usuario);
        $resumen = $_SESSION['usuario'];

        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Chats WHERE Id_UsuarioDestino = ? AND Leido = 0");
        $consulta->execute([$idUsuario]);
        $resumen['chatSinLeer'] = (int)$consulta->fetchColumn();

        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Mensajes WHERE Id_UsuarioDestino = ? AND Canal = 'Pagina' AND Leido = 0");
        $consulta->execute([$idUsuario]);
        $resumen['mensajesSinLeer'] = (int)$consulta->fetchColumn();

        $resumen['carrito'] = 0;
        if ($usuario['Rol'] === ROL_CLIENTE) {
            $consulta = $this->conexion->prepare("SELECT COALESCE(SUM(d.Cantidad), 0) FROM DetallesCarrito d
                JOIN CarritosUniversales c ON c.Id_Carrito = d.Id_Carrito WHERE c.Id_Usuario = ? AND c.Estado = 'Pendiente'");
            $consulta->execute([$idUsuario]);
            $resumen['carrito'] = (int)$consulta->fetchColumn();
        }

        $resumen['tienda'] = null;
        if ($usuario['Rol'] === ROL_VENDEDOR) {
            $consulta = $this->conexion->prepare("SELECT Id_Tienda, Nombre_Tienda, Logo, Paleta_Colores FROM Tiendas WHERE Id_Usuario = ?");
            $consulta->execute([$idUsuario]);
            $resumen['tienda'] = $consulta->fetch() ?: null;
        }
        return $resumen;
    }

    public function perfil($idUsuario)
    {
        $consulta = $this->conexion->prepare("SELECT Id_Usuario, Nombre, Apellido, Correo, Telefono, Direccion_Envio, Rol, Foto_Perfil, Tipo_Login, Fecha_Registro
            FROM Usuarios WHERE Id_Usuario = ?");
        $consulta->execute([$idUsuario]);
        $perfil = $consulta->fetch();

        $consulta = $this->conexion->prepare("SELECT p.Nombre_Tienda_Solicitada, p.Estado, p.Fecha, c.Nombre_Categoria
            FROM PeticionesCreacionTienda p JOIN Categorias c ON c.Id_Categoria = p.Id_Categoria
            WHERE p.Id_Usuario = ? ORDER BY p.Fecha DESC");
        $consulta->execute([$idUsuario]);
        $perfil['solicitudes'] = $consulta->fetchAll();
        return $perfil;
    }

    public function actualizarPerfil($idUsuario, $datos, $foto)
    {
        $sql = "UPDATE Usuarios SET Nombre = ?, Apellido = ?, Telefono = ?, Direccion_Envio = ?" . ($foto ? ", Foto_Perfil = ?" : "") . " WHERE Id_Usuario = ?";
        $valores = [$datos['nombre'], $datos['apellido'], $datos['telefono'], $datos['direccion']];
        if ($foto) {
            $valores[] = $foto;
        }
        $valores[] = $idUsuario;
        $this->conexion->prepare($sql)->execute($valores);
        $this->guardarEnSesion($this->buscarPorId($idUsuario));
    }

    public function cambiarContrasena($idUsuario, $actual, $nueva)
    {
        $usuario = $this->buscarPorId($idUsuario);
        if ($usuario['Tipo_Login'] !== 'Tradicional') {
            throw new Exception("Inicias sesión con Google, no tienes una contraseña que cambiar.", 400);
        }
        if (!verificarContrasena($actual, $usuario['Contraseña'])) {
            throw new Exception("La contraseña actual no es correcta.", 400);
        }
        validarContrasenaNueva($nueva);
        $this->conexion->prepare("UPDATE Usuarios SET Contraseña = ? WHERE Id_Usuario = ?")
            ->execute([password_hash($nueva, PASSWORD_DEFAULT), $idUsuario]);
    }

    public function tieneSolicitudPendiente($idUsuario)
    {
        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM PeticionesCreacionTienda WHERE Id_Usuario = ? AND Estado = 'Pendiente'");
        $consulta->execute([$idUsuario]);
        return (int)$consulta->fetchColumn() > 0;
    }

    public function solicitarTienda($idUsuario, $nombreTienda, $idCategoria, $documentos)
    {
        $sql = "INSERT INTO PeticionesCreacionTienda (Id_Usuario, Nombre_Tienda_Solicitada, Id_Categoria, DocumentosAdjuntos, Estado, Fecha)
                VALUES (?, ?, ?, ?, 'Pendiente', ?)";
        $this->conexion->prepare($sql)->execute([$idUsuario, $nombreTienda, $idCategoria, json_encode($documentos, JSON_UNESCAPED_SLASHES), ahora()]);
    }

    public function categorias()
    {
        return $this->conexion->query("SELECT Id_Categoria, Nombre_Categoria FROM Categorias ORDER BY Nombre_Categoria")->fetchAll();
    }
}
