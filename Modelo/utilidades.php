<?php
/* Funciones compartidas por todos los modelos: sesión, respuestas JSON, precios, archivos,
   notificaciones y moderación. Equivalen a los Services del proyecto en C#. */
require_once __DIR__ . '/../Config/conexion.php';

date_default_timezone_set('America/Bogota');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

const ROL_CLIENTE = 'Cliente';
const ROL_VENDEDOR = 'Vendedor';
const ROL_ADMIN = 'Admin';

const VENTA_PENDIENTE = 'Pendiente';
const VENTA_EN_PROCESO = 'En proceso';
const VENTA_FINALIZADO = 'Finalizado';
const VENTA_CANCELADA = 'Cancelada';

const ENTREGA_RETIRO = 'RetiroTienda';
const ENTREGA_DOMICILIO_PROPIO = 'DomicilioPropio';
const ENTREGA_DOMICILIO_OTRO = 'DomicilioOtro';

const METODOS_PAGO = ['Contraentrega', 'PSE', 'Tarjeta', 'QR'];

/* Condición SQL de "rebaja vigente" y precio que se cobra hoy, para un producto con alias p.
   La rebaja rige desde el inicio del día de inicio hasta el final del día de fin (ambos inclusive). */
const SQL_REBAJA_VIGENTE = "(p.Rebaja_Temporal = 1 AND p.Precio_Rebajado IS NOT NULL
    AND (p.Fecha_Inicio_Rebaja IS NULL OR DATE(p.Fecha_Inicio_Rebaja) <= NOW())
    AND (p.Fecha_Fin_Rebaja IS NULL OR DATE(p.Fecha_Fin_Rebaja) + INTERVAL 1 DAY > NOW()))";
const SQL_PRECIO_VIGENTE = "(CASE WHEN " . SQL_REBAJA_VIGENTE . " THEN p.Precio_Rebajado ELSE p.Precio END)";

const PALABRAS_PROHIBIDAS = [
    "idiota", "estupido", "estúpido", "maldito", "imbecil", "imbécil",
    "perra", "perro", "puta", "puto", "hijueputa", "hijoeputa", "hp",
    "gonorrea", "malparido", "malparida", "marica", "maricon", "maricón",
    "mierda", "pendejo", "pendeja", "cabron", "cabrón", "zorra",
    "verga", "gilipollas", "culicagado", "guevon", "güevón", "gueva",
    "coño", "chimba", "carechimba", "hijodeputa", "sapa", "sapo"
];

function conexionBD()
{
    static $pdo = null;
    if ($pdo === null) {
        $conexionDB = new conexion();
        $pdo = $conexionDB->conectar();
        $pdo->exec("SET time_zone = '-05:00'");
    }
    return $pdo;
}

function ahora()
{
    return date('Y-m-d H:i:s');
}

/* ---------------------------- Respuestas JSON ---------------------------- */

function responder($codigo, $exito, $mensaje = '', $datos = null)
{
    http_response_code($codigo);
    $respuesta = ["success" => $exito, "message" => $mensaje];
    if ($datos !== null) {
        $respuesta["data"] = $datos;
    }
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE);
    exit;
}

/* Errores comunes de todos los endpoints: misma forma que guardarPerfil.php de Club Acerias. */
function manejarError($e)
{
    if ($e instanceof PDOException) {
        if ($e->getCode() == 23000) {
            responder(409, false, "Error: el registro ya existe o está en uso.");
        }
        responder(500, false, "Error de base de datos: " . $e->getMessage());
    }
    if ($e instanceof Error) {
        responder(500, false, "Error interno: " . $e->getMessage());
    }
    $codigo = (int)$e->getCode();
    responder($codigo >= 400 && $codigo < 600 ? $codigo : 400, false, $e->getMessage());
}

/* Lee el cuerpo de la petición: JSON (fetch con JSON.stringify) o formulario multipart (FormData con archivos). */
function leerDatos()
{
    $tipo = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($tipo, 'application/json') !== false) {
        $datos = json_decode(file_get_contents('php://input'), true);
        if (!is_array($datos) || json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Datos inválidos", 400);
        }
        return $datos;
    }
    return $_POST;
}

function exigirPost()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Metodo HTTP no permitido", 405);
    }
}

function texto($datos, $campo, $largoMaximo = 1000)
{
    $valor = trim((string)($datos[$campo] ?? ''));
    return mb_substr($valor, 0, $largoMaximo);
}

function entero($datos, $campo, $defecto = 0)
{
    return isset($datos[$campo]) && is_numeric($datos[$campo]) ? (int)$datos[$campo] : $defecto;
}

function decimalONulo($datos, $campo)
{
    return isset($datos[$campo]) && $datos[$campo] !== '' && is_numeric($datos[$campo]) ? round((float)$datos[$campo], 2) : null;
}

function fechaONula($datos, $campo)
{
    $valor = trim((string)($datos[$campo] ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? $valor : null;
}

/* ---------------------------- Sesión ---------------------------- */

function usuarioSesion()
{
    return $_SESSION['usuario'] ?? null;
}

/* Exige sesión (y uno de los roles indicados). Revalida en la base cada petición: si el admin bloqueó la cuenta
   o le cambió el rol, se nota de inmediato (equivale a ValidadorSesion del proyecto en C#). */
function requerirRol(...$roles)
{
    $usuario = usuarioSesion();
    if (!$usuario) {
        throw new Exception("Debes iniciar sesión para continuar.", 401);
    }
    $consulta = conexionBD()->prepare("SELECT Rol, Estado_Cuenta, Fecha_Bloqueo_Fin FROM Usuarios WHERE Id_Usuario = ?");
    $consulta->execute([$usuario['id']]);
    $actual = $consulta->fetch();
    $bloqueado = $actual && $actual['Estado_Cuenta'] === 'Bloqueado'
        && (!$actual['Fecha_Bloqueo_Fin'] || strtotime($actual['Fecha_Bloqueo_Fin']) > time());
    if (!$actual || $bloqueado) {
        $_SESSION = [];
        throw new Exception("Tu sesión terminó. Inicia sesión de nuevo.", 401);
    }
    if ($actual['Rol'] !== $usuario['rol']) {
        $_SESSION['usuario']['rol'] = $actual['Rol'];
        $usuario['rol'] = $actual['Rol'];
    }
    if ($roles && !in_array($usuario['rol'], $roles, true)) {
        throw new Exception("No tienes permiso para esta acción.", 403);
    }
    return $usuario;
}

/* ---------------------------- Contraseñas ---------------------------- */

/* Acepta las contraseñas nuevas (password_hash) y las heredadas del proyecto en C# (ASP.NET Identity V3:
   PBKDF2 con HMAC-SHA256/512), así las cuentas que ya existían siguen entrando con su contraseña. */
function verificarContrasena($plano, $hash)
{
    if (str_starts_with($hash, '$2y$') || str_starts_with($hash, '$argon')) {
        return password_verify($plano, $hash);
    }
    $bytes = base64_decode($hash, true);
    if ($bytes === false || strlen($bytes) < 13 || ord($bytes[0]) !== 0x01) {
        return false;
    }
    $prf = unpack('N', substr($bytes, 1, 4))[1];
    $iteraciones = unpack('N', substr($bytes, 5, 4))[1];
    $largoSal = unpack('N', substr($bytes, 9, 4))[1];
    $algoritmos = [0 => 'sha1', 1 => 'sha256', 2 => 'sha512'];
    if (!isset($algoritmos[$prf]) || strlen($bytes) < 13 + $largoSal + 16) {
        return false;
    }
    $sal = substr($bytes, 13, $largoSal);
    $esperado = substr($bytes, 13 + $largoSal);
    $calculado = hash_pbkdf2($algoritmos[$prf], $plano, $sal, $iteraciones, strlen($esperado), true);
    return hash_equals($esperado, $calculado);
}

function validarContrasenaNueva($contrasena)
{
    if (strlen($contrasena) < 8 || !preg_match('/[A-Za-z]/', $contrasena) || !preg_match('/\d/', $contrasena)) {
        throw new Exception("La contraseña debe tener mínimo 8 caracteres, con al menos una letra y un número.", 400);
    }
}

/* ---------------------------- Precios ---------------------------- */

function rebajaVigente($producto)
{
    $hoy = date('Y-m-d');
    return (int)$producto['Rebaja_Temporal'] === 1
        && $producto['Precio_Rebajado'] !== null
        && (!$producto['Fecha_Inicio_Rebaja'] || substr($producto['Fecha_Inicio_Rebaja'], 0, 10) <= $hoy)
        && (!$producto['Fecha_Fin_Rebaja'] || substr($producto['Fecha_Fin_Rebaja'], 0, 10) >= $hoy);
}

function precioEfectivo($producto)
{
    return rebajaVigente($producto) ? (float)$producto['Precio_Rebajado'] : (float)$producto['Precio'];
}

function pesos($valor)
{
    return '$' . number_format((float)$valor, 0, ',', '.');
}

function nombreVisible($nombre, $apellido)
{
    $apellido = trim((string)$apellido);
    return $apellido === '' ? $nombre : $nombre . ' ' . mb_strtoupper(mb_substr($apellido, 0, 1)) . '.';
}

/* ---------------------------- Archivos ---------------------------- */

/* Guarda un archivo subido en Assets/uploads/<carpeta> (público) o privado/<carpeta> (documentos y comprobantes).
   Valida tamaño y tipo real del contenido; devuelve la ruta relativa a la raíz del proyecto. */
function guardarArchivo($archivo, $carpeta, $permitirPdf = false, $privado = false)
{
    if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("No se pudo subir el archivo.", 400);
    }
    if ($archivo['size'] > 5 * 1024 * 1024) {
        throw new Exception("El archivo no puede pesar más de 5 MB.", 400);
    }
    $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if ($permitirPdf) {
        $tipos['application/pdf'] = 'pdf';
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset($tipos[$mime])) {
        throw new Exception($permitirPdf ? "Solo se permiten imágenes (JPG, PNG, WEBP) o PDF." : "Solo se permiten imágenes JPG, PNG, WEBP o GIF.", 400);
    }
    $base = $privado ? "privado/$carpeta" : "Assets/uploads/$carpeta";
    $directorio = __DIR__ . '/../' . $base;
    if (!is_dir($directorio)) {
        mkdir($directorio, 0775, true);
    }
    $nombre = bin2hex(random_bytes(16)) . '.' . $tipos[$mime];
    if (!move_uploaded_file($archivo['tmp_name'], "$directorio/$nombre")) {
        throw new Exception("No se pudo guardar el archivo.", 500);
    }
    return "$base/$nombre";
}

function eliminarArchivo($ruta)
{
    if ($ruta && (str_starts_with($ruta, 'Assets/uploads/') || str_starts_with($ruta, 'privado/'))) {
        $completa = __DIR__ . '/../' . $ruta;
        if (is_file($completa)) {
            unlink($completa);
        }
    }
}

/* ---------------------------- Notificaciones y moderación ---------------------------- */

/* Deja un aviso en la bandeja de mensajes del usuario destino (Canal "Pagina"). */
function notificar($idOrigen, $idDestino, $asunto, $contenido)
{
    $sql = "INSERT INTO Mensajes (Id_UsuarioOrigen, Id_UsuarioDestino, Canal, Contenido, Fecha, Estado_Entrega, Leido)
            VALUES (?, ?, 'Pagina', ?, ?, 'Enviado', 0)";
    $separador = preg_match('/[.!?]$/u', $asunto) ? ' ' : '. ';
    $texto = mb_substr($asunto === '' ? $contenido : $asunto . $separador . $contenido, 0, 1000);
    conexionBD()->prepare($sql)->execute([$idOrigen, $idDestino, $texto, ahora()]);
}

function idAdministrador()
{
    $id = conexionBD()->query("SELECT Id_Usuario FROM Usuarios WHERE Rol = 'Admin' ORDER BY Id_Usuario LIMIT 1")->fetchColumn();
    return $id ? (int)$id : null;
}

function contienePalabraProhibida($texto)
{
    foreach (PALABRAS_PROHIBIDAS as $palabra) {
        if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($palabra, '/') . '(?![\p{L}\p{N}])/iu', $texto)) {
            return true;
        }
    }
    return false;
}

/* Suma una infracción (grosería en el chat o reporte recibido); a las 10 bloquea la cuenta 3 meses. */
function registrarInfraccion($idUsuario)
{
    $pdo = conexionBD();
    $consulta = $pdo->prepare("SELECT * FROM Usuarios WHERE Id_Usuario = ?");
    $consulta->execute([$idUsuario]);
    $usuario = $consulta->fetch();
    if (!$usuario || $usuario['Rol'] === ROL_ADMIN || $usuario['Estado_Cuenta'] === 'Bloqueado') {
        return;
    }
    $infracciones = (int)$usuario['Contador_Infracciones'] + 1;
    if ($infracciones >= 10) {
        $fin = date('Y-m-d H:i:s', strtotime('+3 months'));
        $motivo = "Bloqueo automático: acumulaste 10 infracciones (groserías en el chat o reportes de otros usuarios).";
        $pdo->prepare("UPDATE Usuarios SET Estado_Cuenta = 'Bloqueado', Fecha_Bloqueo_Fin = ?, Motivo_Bloqueo = ?, Contador_Infracciones = 0 WHERE Id_Usuario = ?")
            ->execute([$fin, $motivo, $idUsuario]);
        $admin = idAdministrador() ?? $idUsuario;
        notificar($admin, $idUsuario, "Tu cuenta fue bloqueada automáticamente", "$motivo Estará bloqueada hasta el " . date('d/m/Y', strtotime($fin)) . ".");
        if ($admin !== $idUsuario) {
            notificar($admin, $admin, "Bloqueo automático aplicado", "El usuario {$usuario['Nombre']} {$usuario['Apellido']} ({$usuario['Correo']}) fue bloqueado por acumular 10 infracciones.");
        }
    } else {
        $pdo->prepare("UPDATE Usuarios SET Contador_Infracciones = ? WHERE Id_Usuario = ?")->execute([$infracciones, $idUsuario]);
    }
}

/* ---------------------------- Seguimiento del envío ---------------------------- */

function flujoEnvio($tipoEntrega)
{
    return $tipoEntrega === ENTREGA_RETIRO
        ? ['Recibido', 'Preparando', 'Listo para retirar', 'Entregado']
        : ['Recibido', 'Empacando', 'Enviado', 'Entregado'];
}

/* Etapas a las que se puede pasar desde la actual: solo se avanza, nunca se retrocede. */
function siguientesEnvio($tipoEntrega, $actual)
{
    $flujo = flujoEnvio($tipoEntrega);
    $posicion = array_search($actual, $flujo, true);
    return array_values(array_slice($flujo, $posicion === false ? 1 : $posicion + 1));
}

function avisoEnvio($estado, $tienda, $direccion, $esperaConfirmacion)
{
    switch ($estado) {
        case 'Empacando':
            return ["Tu pedido se está empacando", "$tienda está empacando tu pedido."];
        case 'Preparando':
            return ["Tu pedido se está preparando", "$tienda está preparando tu pedido."];
        case 'Enviado':
            return ["¡Tu pedido va en camino!", "$tienda ya envió tu pedido."];
        case 'Listo para retirar':
            return ["Tu pedido está listo para retirar", "Tu pedido en $tienda ya está listo para que lo retires" . ($direccion ? " en $direccion." : ".")];
        case 'Entregado':
            return ["Tu pedido fue marcado como entregado", "$tienda marcó tu pedido como entregado." .
                ($esperaConfirmacion ? " Si ya lo recibiste, confírmalo en Mis pedidos para finalizar la compra." : "")];
        default:
            return ["Actualización de tu pedido", "$tienda actualizó el estado de tu pedido a \"$estado\"."];
    }
}
