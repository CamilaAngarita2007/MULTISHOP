<?php
require_once __DIR__ . '/utilidades.php';
require_once __DIR__ . '/Cupon.php';

/* Chat entre clientes y vendedores (el administrador habla con cualquiera) y bandeja de avisos de la plataforma.
   En vez de SignalR, la conversación abierta pregunta cada pocos segundos si hay mensajes nuevos. */
class chat
{
    const LARGO_MAXIMO = 1000;

    private $conexion;
    private $idUsuario;

    public function __construct($idUsuario)
    {
        $this->conexion = conexionBD();
        $this->idUsuario = (int)$idUsuario;
    }

    private function usuario($id)
    {
        $consulta = $this->conexion->prepare("SELECT Id_Usuario, Nombre, Apellido, Rol, Foto_Perfil FROM Usuarios WHERE Id_Usuario = ?");
        $consulta->execute([$id]);
        return $consulta->fetch();
    }

    /* Admin con cualquiera; clientes con vendedores. No hay chat entre clientes, entre vendedores ni consigo mismo. */
    public static function puedenConversar($a, $b)
    {
        if (!$a || !$b || (int)$a['Id_Usuario'] === (int)$b['Id_Usuario']) return false;
        if ($a['Rol'] === ROL_ADMIN || $b['Rol'] === ROL_ADMIN) return true;
        return ($a['Rol'] === ROL_CLIENTE && $b['Rol'] === ROL_VENDEDOR) || ($a['Rol'] === ROL_VENDEDOR && $b['Rol'] === ROL_CLIENTE);
    }

    public function contactos()
    {
        $yo = $this->idUsuario;
        $consulta = $this->conexion->prepare("SELECT x.Otro, x.Fecha, x.SinLeer, u.Nombre, u.Apellido, u.Rol, u.Foto_Perfil,
                (SELECT c2.Mensaje FROM Chats c2 WHERE (c2.Id_UsuarioOrigen = ? AND c2.Id_UsuarioDestino = x.Otro) OR (c2.Id_UsuarioOrigen = x.Otro AND c2.Id_UsuarioDestino = ?)
                 ORDER BY c2.Fecha DESC, c2.Id_Chat DESC LIMIT 1) AS Ultimo,
                (SELECT t.Nombre_Tienda FROM Tiendas t WHERE t.Id_Usuario = x.Otro LIMIT 1) AS Tienda
            FROM (SELECT IF(c.Id_UsuarioOrigen = ?, c.Id_UsuarioDestino, c.Id_UsuarioOrigen) AS Otro, MAX(c.Fecha) AS Fecha,
                    SUM(c.Id_UsuarioDestino = ? AND c.Leido = 0) AS SinLeer
                  FROM Chats c WHERE c.Id_UsuarioOrigen = ? OR c.Id_UsuarioDestino = ? GROUP BY Otro) x
            JOIN Usuarios u ON u.Id_Usuario = x.Otro ORDER BY x.Fecha DESC");
        $consulta->execute([$yo, $yo, $yo, $yo, $yo, $yo]);
        $resultado = ['contactos' => $consulta->fetchAll(), 'usuarios' => []];

        // El admin puede iniciar chat con cualquier usuario.
        if ($this->usuario($yo)['Rol'] === ROL_ADMIN) {
            $consulta = $this->conexion->prepare("SELECT Id_Usuario, Nombre, Apellido, Rol FROM Usuarios WHERE Id_Usuario <> ? ORDER BY Nombre, Apellido");
            $consulta->execute([$yo]);
            $resultado['usuarios'] = $consulta->fetchAll();
        }
        return $resultado;
    }

    private function formatear($m)
    {
        $cupon = null;
        if ($m['Codigo']) {
            $cupon = ['codigo' => $m['Codigo'], 'descripcion' => cupon::describir($m), 'vigencia' => date('d/m/Y', strtotime($m['Fecha_Fin']))];
        }
        return ['id' => (int)$m['Id_Chat'], 'origen' => (int)$m['Id_UsuarioOrigen'], 'texto' => $m['Mensaje'],
            'hora' => date('H:i', strtotime($m['Fecha'])), 'fecha' => date('d/m/Y', strtotime($m['Fecha'])), 'cupon' => $cupon];
    }

    private function mensajes($idOtro, $desdeId = 0)
    {
        $consulta = $this->conexion->prepare("SELECT ch.Id_Chat, ch.Id_UsuarioOrigen, ch.Mensaje, ch.Fecha, cu.Codigo, cu.Tipo_Descuento, cu.Valor, cu.Fecha_Fin
            FROM Chats ch LEFT JOIN Cupones cu ON cu.Id_cupones = ch.Id_Cupon
            WHERE ((ch.Id_UsuarioOrigen = ? AND ch.Id_UsuarioDestino = ?) OR (ch.Id_UsuarioOrigen = ? AND ch.Id_UsuarioDestino = ?)) AND ch.Id_Chat > ?
            ORDER BY ch.Fecha, ch.Id_Chat");
        $consulta->execute([$this->idUsuario, $idOtro, $idOtro, $this->idUsuario, $desdeId]);
        return array_map([$this, 'formatear'], $consulta->fetchAll());
    }

    private function marcarLeidos($idOtro)
    {
        $this->conexion->prepare("UPDATE Chats SET Leido = 1 WHERE Id_UsuarioDestino = ? AND Id_UsuarioOrigen = ? AND Leido = 0")->execute([$this->idUsuario, $idOtro]);
    }

    public function conversacion($idOtro)
    {
        $yo = $this->usuario($this->idUsuario);
        $otro = $this->usuario($idOtro);
        if (!$otro) throw new Exception("El usuario no existe.", 404);
        $mensajes = $this->mensajes($idOtro);
        // Se puede releer un historial que ya existe, pero no abrir una conversación nueva con quien no corresponde.
        if (!$mensajes && !self::puedenConversar($yo, $otro)) throw new Exception("No puedes escribirle a esta persona.", 403);
        $this->marcarLeidos($idOtro);

        $consulta = $this->conexion->prepare("SELECT Nombre_Tienda FROM Tiendas WHERE Id_Usuario = ? LIMIT 1");
        $consulta->execute([$idOtro]);
        $otro['Tienda'] = $consulta->fetchColumn() ?: null;

        $misCupones = [];
        if ($yo['Rol'] === ROL_VENDEDOR && $otro['Rol'] === ROL_CLIENTE) {
            $consulta = $this->conexion->prepare("SELECT c.Id_cupones, c.Codigo, c.Tipo_Descuento, c.Valor FROM Cupones c JOIN Tiendas t ON t.Id_Tienda = c.Id_Tienda
                WHERE t.Id_Usuario = ? AND c.Estado = 'Activo' AND DATE(c.Fecha_Fin) >= CURDATE() ORDER BY c.Codigo");
            $consulta->execute([$this->idUsuario]);
            $misCupones = $consulta->fetchAll();
        }
        return ['otro' => $otro, 'mensajes' => $mensajes, 'puedeEscribir' => self::puedenConversar($yo, $otro), 'misCupones' => $misCupones];
    }

    public function nuevos($idOtro, $desdeId)
    {
        $mensajes = $this->mensajes($idOtro, $desdeId);
        if ($mensajes) $this->marcarLeidos($idOtro);
        return $mensajes;
    }

    public function enviar($idOtro, $texto)
    {
        $yo = $this->usuario($this->idUsuario);
        $otro = $this->usuario($idOtro);
        if (!self::puedenConversar($yo, $otro)) throw new Exception("No puedes escribirle a esta persona.", 403);
        $texto = trim($texto);
        if ($texto === '') throw new Exception("Escribe un mensaje.", 400);
        if (mb_strlen($texto) > self::LARGO_MAXIMO) throw new Exception("El mensaje es demasiado largo (máximo 1.000 caracteres).", 400);
        if (contienePalabraProhibida($texto)) {
            // El mensaje NO se guarda ni se entrega: solo queda la advertencia y una infracción para quien lo escribió.
            registrarInfraccion($this->idUsuario);
            throw new Exception("Advertencia: tu mensaje no fue enviado porque contiene lenguaje ofensivo. Evita el uso de groserías en el chat.", 400);
        }
        $this->conexion->prepare("INSERT INTO Chats (Id_UsuarioOrigen, Id_UsuarioDestino, Mensaje, Fecha, Estado, Leido) VALUES (?, ?, ?, ?, 'Activo', 0)")
            ->execute([$this->idUsuario, $idOtro, $texto, ahora()]);
    }

    /* El vendedor comparte uno de sus cupones vigentes con un cliente: llega como mensaje con tarjeta de cupón. */
    public function enviarCupon($idCliente, $idCupon)
    {
        $yo = $this->usuario($this->idUsuario);
        $otro = $this->usuario($idCliente);
        if (!$otro || $otro['Rol'] !== ROL_CLIENTE || !self::puedenConversar($yo, $otro)) throw new Exception("Solo puedes enviar cupones a clientes.", 403);
        $consulta = $this->conexion->prepare("SELECT c.*, t.Nombre_Tienda, (SELECT COUNT(*) FROM CuponesUso u WHERE u.Id_Cupon = c.Id_cupones) AS Usos
            FROM Cupones c JOIN Tiendas t ON t.Id_Tienda = c.Id_Tienda WHERE c.Id_cupones = ? AND t.Id_Usuario = ?");
        $consulta->execute([$idCupon, $this->idUsuario]);
        $cupon = $consulta->fetch();
        if (!$cupon) throw new Exception("El cupón no existe.", 404);
        $estado = cupon::estadoVisible($cupon, (int)$cupon['Usos']);
        if (!in_array($estado, ['Vigente', 'Programado'], true)) throw new Exception("Ese cupón está " . mb_strtolower($estado) . ": no se puede enviar.", 409);
        $texto = "Te comparto el cupón {$cupon['Codigo']}: " . cupon::describir($cupon) . " en {$cupon['Nombre_Tienda']}, válido hasta el " .
            date('d/m/Y', strtotime($cupon['Fecha_Fin'])) . ". Escríbelo al pagar.";
        $this->conexion->prepare("INSERT INTO Chats (Id_UsuarioOrigen, Id_UsuarioDestino, Mensaje, Fecha, Estado, Id_Cupon, Leido) VALUES (?, ?, ?, ?, 'Activo', ?, 0)")
            ->execute([$this->idUsuario, $idCliente, $texto, ahora(), $idCupon]);
        return "Cupón {$cupon['Codigo']} enviado a {$otro['Nombre']} {$otro['Apellido']}.";
    }

    /* Solo se reporta a quien realmente te escribió, y una vez por semana por persona. Suma una infracción al reportado. */
    public function reportar($idOtro, $motivo)
    {
        $reportado = $this->usuario($idOtro);
        $yo = $this->usuario($this->idUsuario);
        if (!$reportado || (int)$idOtro === $this->idUsuario) throw new Exception("El usuario no existe.", 404);
        if ($motivo === '') throw new Exception("Indica el motivo del reporte.", 400);
        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Chats WHERE Id_UsuarioOrigen = ? AND Id_UsuarioDestino = ?");
        $consulta->execute([$idOtro, $this->idUsuario]);
        if (!$consulta->fetchColumn()) throw new Exception("Solo puedes reportar a quien te ha escrito.", 403);

        $marca = "(usuario #$idOtro)";
        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Pqrs WHERE Id_Usuario = ? AND Id_Tienda IS NULL AND Fecha >= ?
            AND Descripcion LIKE 'Reporte de chat contra%' AND Descripcion LIKE ?");
        $consulta->execute([$this->idUsuario, date('Y-m-d H:i:s', strtotime('-7 days')), '%' . $marca . '%']);
        if ($consulta->fetchColumn()) throw new Exception("Ya reportaste a esta persona esta semana. El administrador está revisando el caso.", 409);

        $ultimos = array_slice($this->mensajes($idOtro), -10);
        $resumen = implode(' | ', array_column($ultimos, 'texto'));
        $descripcion = mb_substr("Reporte de chat contra {$reportado['Nombre']} {$reportado['Apellido']} $marca. Motivo: $motivo. Últimos mensajes: $resumen", 0, 1000);
        $this->conexion->prepare("INSERT INTO Pqrs (Id_Usuario, Id_Tienda, Tipo, Descripcion, Estado, Fecha) VALUES (?, NULL, 'Queja', ?, 'Pendiente', ?)")
            ->execute([$this->idUsuario, $descripcion, ahora()]);

        foreach ($this->conexion->query("SELECT Id_Usuario FROM Usuarios WHERE Rol = 'Admin'")->fetchAll(PDO::FETCH_COLUMN) as $admin) {
            notificar($this->idUsuario, $admin, "Reporte de chat recibido",
                "{$yo['Nombre']} {$yo['Apellido']} ({$yo['Rol']}) reportó una conversación con {$reportado['Nombre']} {$reportado['Apellido']}. Motivo: $motivo");
        }
        notificar($this->idUsuario, $idOtro, "Fuiste reportado en un chat",
            "Un usuario reportó tu conversación por comportamiento inapropiado. Un administrador de MultiShop revisará el caso.");
        registrarInfraccion($idOtro);
        return "Reportaste esta conversación. El administrador y el usuario fueron notificados.";
    }

    /* Bandeja: avisos de la plataforma. Abrirla los marca como leídos. */
    public function bandeja()
    {
        $consulta = $this->conexion->prepare("SELECT m.Id_Mensaje, m.Contenido, m.Fecha, m.Leido, u.Nombre, u.Apellido, u.Rol
            FROM Mensajes m JOIN Usuarios u ON u.Id_Usuario = m.Id_UsuarioOrigen
            WHERE m.Id_UsuarioDestino = ? AND m.Canal = 'Pagina' ORDER BY m.Fecha DESC, m.Id_Mensaje DESC LIMIT 200");
        $consulta->execute([$this->idUsuario]);
        $mensajes = $consulta->fetchAll();
        $this->conexion->prepare("UPDATE Mensajes SET Leido = 1 WHERE Id_UsuarioDestino = ? AND Canal = 'Pagina' AND Leido = 0")->execute([$this->idUsuario]);
        return $mensajes;
    }
}
