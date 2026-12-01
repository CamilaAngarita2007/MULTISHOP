<?php
require_once __DIR__ . '/utilidades.php';

/* Panel del vendedor: su tienda, productos, avisos, PQRS, calificaciones, ventas, estadísticas y membresía. */
class vendedor
{
    const MAX_IMAGENES_ADICIONALES = 5;

    private $conexion;
    private $idUsuario;
    private $tienda;

    public function __construct($idUsuario)
    {
        $this->conexion = conexionBD();
        $this->idUsuario = (int)$idUsuario;
        $consulta = $this->conexion->prepare("SELECT * FROM Tiendas WHERE Id_Usuario = ?");
        $consulta->execute([$this->idUsuario]);
        $this->tienda = $consulta->fetch();
        if (!$this->tienda) {
            throw new Exception("Aún no tienes una tienda asignada. Contacta al administrador.", 404);
        }
    }

    public function idTienda()
    {
        return (int)$this->tienda['Id_Tienda'];
    }

    public function resumen()
    {
        $id = $this->idTienda();
        $contar = function ($sql) use ($id) {
            $c = $this->conexion->prepare($sql);
            $c->execute([$id]);
            return $c->fetchColumn();
        };
        $consulta = $this->conexion->prepare("SELECT * FROM MembresiasVendedor WHERE Id_Tienda = ? ORDER BY Fecha_Fin_Membresia DESC LIMIT 1");
        $consulta->execute([$id]);
        return [
            'tienda' => $this->tienda,
            'productos' => (int)$contar("SELECT COUNT(*) FROM Productos WHERE Id_Tienda = ? AND Activo = 1"),
            'pqrsPendientes' => (int)$contar("SELECT COUNT(*) FROM Pqrs WHERE Id_Tienda = ? AND Estado = 'Pendiente'"),
            'ventasAbiertas' => (int)$contar("SELECT COUNT(*) FROM HistorialVentas WHERE Id_Tienda = ? AND Estado IN ('Pendiente', 'En proceso')"),
            'ganancias' => (float)$contar("SELECT COALESCE(SUM(Total), 0) FROM HistorialVentas WHERE Id_Tienda = ? AND Estado = 'Finalizado'"),
            'membresia' => $consulta->fetch() ?: null
        ];
    }

    /* ---------- Tienda ---------- */
    
     public function datosTienda()
    {
        $t = $this->tienda;
        $t['metodos'] = array_values(array_filter(explode(',', (string)$t['Metodos_Pago_Habilitados'])));
        unset($t['Documentos_Adjuntos']);
        return $t;
    }

    public function editarTienda($datos, $archivos)
    {
        $nombre = texto($datos, 'nombre', 150);
        if ($nombre === '') throw new Exception("El nombre de la tienda es obligatorio.", 400);
        $idCategoria = entero($datos, 'idCategoria');
        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Categorias WHERE Id_Categoria = ?");
        $consulta->execute([$idCategoria]);
        if (!$consulta->fetchColumn()) throw new Exception("Selecciona una categoría válida.", 400);

        // 1 o 2 colores base en formato #RRGGBB; el sitio deriva el resto de la paleta.
        $colores = array_slice(array_values(array_filter(
            [strtoupper(texto($datos, 'color1', 7)), strtoupper(texto($datos, 'color2', 7))],
            fn($c) => preg_match('/^#[0-9A-F]{6}$/', $c))), 0, 2);
        if (!$colores) throw new Exception("Elige al menos un color para tu tienda.", 400);
        if (count($colores) === 2 && empty($datos['usarColor2'])) $colores = [$colores[0]];

        $metodos = array_values(array_intersect(METODOS_PAGO, (array)($datos['metodos'] ?? [])));
        if (!$metodos) throw new Exception("Habilita al menos un método de pago.", 400);

        $logo = guardarArchivo($archivos['logo'] ?? null, 'logos-tienda');
        $fondo = guardarArchivo($archivos['fondo'] ?? null, 'fondos-tienda');
        $qr = in_array('QR', $metodos, true) ? guardarArchivo($archivos['qr'] ?? null, 'qr-tienda') : null;
        if (in_array('QR', $metodos, true) && !$qr && !$this->tienda['Imagen_QR']) {
            throw new Exception("Para recibir pagos por QR sube la imagen de tu código QR.", 400);
        }

        // Sin el método QR habilitado, la imagen del código QR se quita.
        $imagenQr = in_array('QR', $metodos, true) ? ($qr ?? $this->tienda['Imagen_QR']) : null;
        $sql = "UPDATE Tiendas SET Nombre_Tienda = ?, Id_Categoria = ?, Direccion = ?, Horario = ?, Paleta_Colores = ?, Metodos_Pago_Habilitados = ?,
                Logo = COALESCE(?, Logo), Fondo_Navbar = COALESCE(?, Fondo_Navbar), Imagen_QR = ? WHERE Id_Tienda = ?";
        $this->conexion->prepare($sql)->execute([$nombre, $idCategoria, texto($datos, 'direccion', 250) ?: null, texto($datos, 'horario', 150) ?: null,
            implode(',', $colores), implode(',', $metodos), $logo, $fondo, $imagenQr, $this->idTienda()]);
    }