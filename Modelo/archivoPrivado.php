<?php
/* Entrega documentos de tienda y comprobantes QR (carpeta privado/) solo a quien puede verlos:
   el administrador, o el vendedor/cliente dueño del pedido en el caso de un comprobante. */
require_once __DIR__ . '/utilidades.php';

try {
    $usuario = requerirRol();
    $ruta = (string)($_GET['ruta'] ?? '');
    if (!preg_match('#^privado/(documentos-tienda|comprobantes-qr)/[a-f0-9]{32}\.(jpg|png|webp|gif|pdf)$#', $ruta)) {
        throw new Exception("Archivo no válido.", 400);
    }
    $permitido = $usuario['rol'] === ROL_ADMIN;
    if (!$permitido && str_starts_with($ruta, 'privado/comprobantes-qr/')) {
        $consulta = conexionBD()->prepare("SELECT COUNT(*) FROM FacturasPorTienda ft JOIN Facturas f ON f.Id_Factura = ft.Id_FacturaUniversal
            JOIN Tiendas t ON t.Id_Tienda = ft.Id_Tienda WHERE ft.Comprobante_QR = ? AND (f.Id_Usuario = ? OR t.Id_Usuario = ?)");
        $consulta->execute([$ruta, $usuario['id'], $usuario['id']]);
        $permitido = (bool)$consulta->fetchColumn();
    }
    $completa = __DIR__ . '/../' . $ruta;
    if (!$permitido || !is_file($completa)) {
        throw new Exception("No tienes acceso a este archivo.", 403);
    }
    header("Content-Type: " . (new finfo(FILEINFO_MIME_TYPE))->file($completa));
    header("Content-Disposition: inline; filename=\"" . basename($ruta) . "\"");
    header("X-Content-Type-Options: nosniff");
    readfile($completa);
} catch (Throwable $e) {
    header("content-type: application/json; charset=UTF-8");
    manejarError($e);
}
