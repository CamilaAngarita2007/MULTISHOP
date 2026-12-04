<?php
require_once __DIR__ . '/utilidades.php';

/* Lo que ve cualquier visitante: inicio, tiendas, búsqueda de productos y detalle de producto. */
class catalogo
{
    const TAMANO_PAGINA = 12;
    const ORDENES = ['novedad', 'precio_asc', 'precio_desc', 'calificacion', 'nombre'];

    private $conexion;
    private $idCliente;

    public function __construct($idCliente = null)
    {
        $this->conexion = conexionBD();
        $this->idCliente = $idCliente;
    }

    /* Columnas que necesita la tarjeta de un producto (precio vigente, calificación, tienda y si es favorito). */
    private function columnasTarjeta()
    {
        $favorito = $this->idCliente
            ? "EXISTS(SELECT 1 FROM Favoritos f WHERE f.Id_Producto = p.Id_Producto AND f.Id_Usuario = " . (int)$this->idCliente . ")"
            : "0";
        return "p.Id_Producto, p.Id_Tienda, p.Nombre_Producto, p.Descripcion, p.Precio, p.Stock, p.Imagen, p.Variante, p.Tiene_Variantes,
                " . SQL_PRECIO_VIGENTE . " AS Precio_Vigente, " . SQL_REBAJA_VIGENTE . " AS En_Oferta,
                t.Nombre_Tienda, t.Logo AS Logo_Tienda, t.Paleta_Colores,
                (SELECT AVG(cp.Puntuacion) FROM CalificacionesProducto cp WHERE cp.Id_Producto = p.Id_Producto) AS Promedio,
                (SELECT COUNT(*) FROM CalificacionesProducto cp WHERE cp.Id_Producto = p.Id_Producto) AS Total_Resenas,
                $favorito AS Es_Favorito";
    }

    private function categoriasConConteo()
    {
        return $this->conexion->query("SELECT c.Id_Categoria, c.Nombre_Categoria,
                (SELECT COUNT(*) FROM Tiendas t WHERE t.Id_Categoria = c.Id_Categoria AND t.Estado = 'Activa') AS Tiendas
            FROM Categorias c ORDER BY c.Id_Categoria")->fetchAll();
    }

    /* Tarjetas de tienda: categoría, promedio de calificación y número de productos publicados. */
    private function tarjetasTienda($condicion = "1 = 1", $parametros = [], $limite = null)
    {
        $sql = "SELECT t.Id_Tienda, t.Nombre_Tienda, t.Logo, t.Paleta_Colores, t.Direccion, t.Horario, t.Fondo_Navbar, c.Nombre_Categoria,
                    (SELECT COUNT(*) FROM Productos p WHERE p.Id_Tienda = t.Id_Tienda AND p.Activo = 1) AS Productos,
                    (SELECT AVG(ca.Puntuacion) FROM Calificaciones ca WHERE ca.Id_Tienda = t.Id_Tienda) AS Promedio,
                    (SELECT COUNT(*) FROM Calificaciones ca WHERE ca.Id_Tienda = t.Id_Tienda) AS Calificaciones
                FROM Tiendas t JOIN Categorias c ON c.Id_Categoria = t.Id_Categoria
                WHERE t.Estado = 'Activa' AND $condicion
                ORDER BY COALESCE(Promedio, 0) DESC, Productos DESC, t.Nombre_Tienda" . ($limite ? " LIMIT " . (int)$limite : "");
        $consulta = $this->conexion->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll();
    }

    public function inicio()
    {
        $activos = "FROM Productos p JOIN Tiendas t ON t.Id_Tienda = p.Id_Tienda WHERE p.Activo = 1 AND t.Estado = 'Activa'";
        $ofertas = $this->conexion->query("SELECT " . $this->columnasTarjeta() . " $activos AND p.Stock > 0 AND " . SQL_REBAJA_VIGENTE .
            " ORDER BY p.Id_Producto DESC LIMIT 4")->fetchAll();
        $nuevos = $this->conexion->query("SELECT " . $this->columnasTarjeta() . " $activos AND p.Stock > 0 AND p.Imagen IS NOT NULL
            ORDER BY p.Id_Producto DESC LIMIT 8")->fetchAll();

        // Carrito de ejemplo del encabezado: un producto real de tres tiendas distintas.
        $ejemplo = [];
        foreach ($nuevos as $p) {
            if (!isset($ejemplo[$p['Id_Tienda']]) && count($ejemplo) < 3) {
                $ejemplo[$p['Id_Tienda']] = $p;
            }
        }

        return [
            'categorias' => $this->categoriasConConteo(),
            'tiendas' => $this->tarjetasTienda("EXISTS(SELECT 1 FROM Productos p WHERE p.Id_Tienda = t.Id_Tienda AND p.Activo = 1)", [], 8),
            'anuncios' => $this->conexion->query("SELECT a.Id_Anuncio, a.Imagen, a.Titulo, a.Id_Tienda FROM Anuncios a
                LEFT JOIN Tiendas t ON t.Id_Tienda = a.Id_Tienda WHERE a.Activo = 1 ORDER BY a.Orden")->fetchAll(),
            'totalTiendas' => (int)$this->conexion->query("SELECT COUNT(*) FROM Tiendas WHERE Estado = 'Activa'")->fetchColumn(),
            'totalProductos' => (int)$this->conexion->query("SELECT COUNT(*) $activos")->fetchColumn(),
            'ofertas' => $ofertas,
            'nuevos' => $nuevos,
            'carritoEjemplo' => array_values($ejemplo)
        ];
    }

    /* Página "Tiendas": todas, por categoría o por nombre (sin distinguir mayúsculas ni tildes, por la colación de MySQL). */
    public function tiendas($idCategoria, $texto)
    {
        $condicion = "1 = 1";
        $parametros = [];
        if ($idCategoria) {
            $condicion .= " AND t.Id_Categoria = ?";
            $parametros[] = $idCategoria;
        }
        if ($texto !== '') {
            $condicion .= " AND t.Nombre_Tienda LIKE ?";
            $parametros[] = '%' . $this->escaparLike($texto) . '%';
        }
        return ['categorias' => $this->categoriasConConteo(), 'tiendas' => $this->tarjetasTienda($condicion, $parametros)];
    }

    private function escaparLike($texto)
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
    }

    /* Filtros del catálogo: texto (cada palabra en nombre o descripción), categoría, rango de precio,
       solo ofertas, solo disponibles, orden y página. Todo llega de la URL, así que se normaliza. */
    public function listarProductos($filtro, $idTienda = null)
    {
        $condicion = "p.Activo = 1 AND t.Estado = 'Activa'";
        $parametros = [];
        if ($idTienda) {
            $condicion .= " AND p.Id_Tienda = ?";
            $parametros[] = $idTienda;
        }

        $texto = mb_substr(trim((string)($filtro['q'] ?? '')), 0, 60);
        $palabras = array_slice(array_filter(explode(' ', $texto)), 0, 5);
        foreach ($palabras as $palabra) {
            $condicion .= " AND (p.Nombre_Producto LIKE ? OR p.Descripcion LIKE ?)";
            $patron = '%' . $this->escaparLike($palabra) . '%';
            array_push($parametros, $patron, $patron);
        }

        $idCategoria = (int)($filtro['categoria'] ?? 0);
        if ($idCategoria && !$idTienda) {
            $condicion .= " AND t.Id_Categoria = ?";
            $parametros[] = $idCategoria;
        }

        $minimo = isset($filtro['min']) && is_numeric($filtro['min']) && $filtro['min'] >= 0 ? (float)$filtro['min'] : null;
        $maximo = isset($filtro['max']) && is_numeric($filtro['max']) && $filtro['max'] >= 0 ? (float)$filtro['max'] : null;
        if ($minimo !== null && $maximo !== null && $minimo > $maximo) {
            [$minimo, $maximo] = [$maximo, $minimo];
        }
        if ($minimo !== null) {
            $condicion .= " AND " . SQL_PRECIO_VIGENTE . " >= ?";
            $parametros[] = $minimo;
        }
        if ($maximo !== null) {
            $condicion .= " AND " . SQL_PRECIO_VIGENTE . " <= ?";
            $parametros[] = $maximo;
        }
        if (!empty($filtro['oferta'])) {
            $condicion .= " AND " . SQL_REBAJA_VIGENTE;
        }
        if (!empty($filtro['disponibles'])) {
            $condicion .= " AND p.Stock > 0";
        }

        $orden = in_array($filtro['orden'] ?? '', self::ORDENES, true) ? $filtro['orden'] : 'novedad';
        $ordenSql = [
            'novedad' => "p.Id_Producto DESC",
            'precio_asc' => "Precio_Vigente ASC, p.Id_Producto",
            'precio_desc' => "Precio_Vigente DESC, p.Id_Producto",
            'calificacion' => "COALESCE(Promedio, 0) DESC, Total_Resenas DESC, p.Id_Producto",
            'nombre' => "p.Nombre_Producto, p.Id_Producto"
        ][$orden];

        $desde = "FROM Productos p JOIN Tiendas t ON t.Id_Tienda = p.Id_Tienda WHERE $condicion";
        $consulta = $this->conexion->prepare("SELECT COUNT(*) $desde");
        $consulta->execute($parametros);
        $total = (int)$consulta->fetchColumn();

        $totalPaginas = max(1, (int)ceil($total / self::TAMANO_PAGINA));
        $pagina = min(max(1, (int)($filtro['pagina'] ?? 1)), $totalPaginas);
        $salto = ($pagina - 1) * self::TAMANO_PAGINA;

        $consulta = $this->conexion->prepare("SELECT " . $this->columnasTarjeta() . " $desde ORDER BY $ordenSql LIMIT " . self::TAMANO_PAGINA . " OFFSET $salto");
        $consulta->execute($parametros);

        return ['productos' => $consulta->fetchAll(), 'total' => $total, 'pagina' => $pagina, 'totalPaginas' => $totalPaginas, 'orden' => $orden];
    }

    /* Vista pública de una tienda: datos, avisos, calificación, cupón vigente más generoso y sus productos filtrados. */
    public function tienda($idTienda, $filtro)
    {
        $consulta = $this->conexion->prepare("SELECT t.Id_Tienda, t.Id_Usuario, t.Nombre_Tienda, t.Logo, t.Paleta_Colores, t.Direccion, t.Horario,
                t.Fondo_Navbar, t.Estado, c.Nombre_Categoria, c.Id_Categoria
            FROM Tiendas t JOIN Categorias c ON c.Id_Categoria = t.Id_Categoria WHERE t.Id_Tienda = ?");
        $consulta->execute([$idTienda]);
        $tienda = $consulta->fetch();
        if (!$tienda || $tienda['Estado'] !== 'Activa') {
            throw new Exception("La tienda no existe o no está disponible.", 404);
        }

        $consulta = $this->conexion->prepare("SELECT Id_Aviso, Tipo, Contenido, Fecha_Publicacion FROM Avisos WHERE Id_Tienda = ? ORDER BY Fecha_Publicacion DESC");
        $consulta->execute([$idTienda]);
        $tienda['avisos'] = $consulta->fetchAll();

        $consulta = $this->conexion->prepare("SELECT AVG(Puntuacion) AS Promedio, COUNT(*) AS Total FROM Calificaciones WHERE Id_Tienda = ?");
        $consulta->execute([$idTienda]);
        $tienda['calificacion'] = $consulta->fetch();

        $consulta = $this->conexion->prepare("SELECT c.Codigo, c.Tipo_Descuento, c.Valor, c.Compra_Minima, c.Fecha_Fin FROM Cupones c
            WHERE c.Id_Tienda = ? AND c.Estado = 'Activo' AND c.Fecha_Inicio <= NOW() AND DATE(c.Fecha_Fin) >= CURDATE()
              AND (c.Usos_Maximos IS NULL OR (SELECT COUNT(*) FROM CuponesUso u WHERE u.Id_Cupon = c.Id_cupones) < c.Usos_Maximos)
            ORDER BY c.Valor DESC LIMIT 1");
        $consulta->execute([$idTienda]);
        $tienda['cupon'] = $consulta->fetch() ?: null;

        $tienda['miCalificacion'] = null;
        if ($this->idCliente) {
            $consulta = $this->conexion->prepare("SELECT Puntuacion, Comentario FROM Calificaciones WHERE Id_Tienda = ? AND Id_Usuario = ?");
            $consulta->execute([$idTienda, $this->idCliente]);
            $tienda['miCalificacion'] = $consulta->fetch() ?: null;
        }

        return ['tienda' => $tienda, 'listado' => $this->listarProductos($filtro, $idTienda)];
    }

    /* Página de un producto: galería, variantes, reseñas paginadas, distribución de estrellas y relacionados. */
    public function producto($idProducto, $paginaResenas, $idUsuario)
    {
        $consulta = $this->conexion->prepare("SELECT " . $this->columnasTarjeta() . ", p.Tallas_Disponibles, p.Fecha_Fin_Rebaja,
                t.Id_Usuario AS Id_Vendedor, t.Direccion, c.Nombre_Categoria, t.Estado AS Estado_Tienda, p.Activo
            FROM Productos p JOIN Tiendas t ON t.Id_Tienda = p.Id_Tienda JOIN Categorias c ON c.Id_Categoria = t.Id_Categoria
            WHERE p.Id_Producto = ?");
        $consulta->execute([$idProducto]);
        $producto = $consulta->fetch();
        if (!$producto || !$producto['Activo'] || $producto['Estado_Tienda'] !== 'Activa') {
            throw new Exception("El producto no existe o ya no está disponible.", 404);
        }

        $galeria = [];
        if ($producto['Imagen']) {
            $galeria[] = ['imagen' => $producto['Imagen'], 'color' => null];
        }
        $consulta = $this->conexion->prepare("SELECT Imagen FROM ProductoImagenes WHERE Id_Producto = ? ORDER BY Orden");
        $consulta->execute([$idProducto]);
        foreach ($consulta->fetchAll() as $imagen) {
            $galeria[] = ['imagen' => $imagen['Imagen'], 'color' => null];
        }

        $consulta = $this->conexion->prepare("SELECT Id_ColorProducto, Nombre_Color, Color_Hex, Imagen FROM ColoresProducto WHERE Id_Producto = ? ORDER BY Id_ColorProducto");
        $consulta->execute([$idProducto]);
        $colores = $producto['Tiene_Variantes'] ? $consulta->fetchAll() : [];
        foreach ($colores as $color) {
            if ($color['Imagen']) {
                $galeria[] = ['imagen' => $color['Imagen'], 'color' => $color['Nombre_Color']];
            }
        }
        $producto['galeria'] = $galeria;
        $producto['colores'] = $colores;
        $producto['tallas'] = $producto['Tiene_Variantes'] && $producto['Tallas_Disponibles']
            ? array_values(array_filter(array_map('trim', explode(',', $producto['Tallas_Disponibles'])))) : [];

        // Reseñas: 5 por página, con el nombre del cliente abreviado ("Ana P.").
        $porPagina = 5;
        $totalPaginas = max(1, (int)ceil($producto['Total_Resenas'] / $porPagina));
        $pagina = min(max(1, $paginaResenas), $totalPaginas);
        $consulta = $this->conexion->prepare("SELECT c.Id_Usuario, c.Puntuacion, c.Comentario, c.Fecha, u.Nombre, u.Apellido
            FROM CalificacionesProducto c JOIN Usuarios u ON u.Id_Usuario = c.Id_Usuario
            WHERE c.Id_Producto = ? ORDER BY c.Fecha DESC LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina));
        $consulta->execute([$idProducto]);
        $resenas = [];
        foreach ($consulta->fetchAll() as $r) {
            $resenas[] = ['nombre' => nombreVisible($r['Nombre'], $r['Apellido']), 'puntuacion' => (int)$r['Puntuacion'],
                'comentario' => $r['Comentario'], 'fecha' => $r['Fecha'], 'esMia' => (int)$r['Id_Usuario'] === (int)$idUsuario];
        }
        $consulta = $this->conexion->prepare("SELECT Puntuacion, COUNT(*) AS N FROM CalificacionesProducto WHERE Id_Producto = ? GROUP BY Puntuacion");
        $consulta->execute([$idProducto]);
        $distribucion = [0, 0, 0, 0, 0];
        foreach ($consulta->fetchAll() as $fila) {
            if ($fila['Puntuacion'] >= 1 && $fila['Puntuacion'] <= 5) {
                $distribucion[$fila['Puntuacion'] - 1] = (int)$fila['N'];
            }
        }
        $producto['resenas'] = ['items' => $resenas, 'pagina' => $pagina, 'totalPaginas' => $totalPaginas, 'distribucion' => $distribucion];

        // Solo opina quien ya recibió el producto (venta finalizada que lo incluye).
        $producto['miResena'] = null;
        $producto['puedeResenar'] = false;
        if ($this->idCliente) {
            $consulta = $this->conexion->prepare("SELECT Puntuacion, Comentario FROM CalificacionesProducto WHERE Id_Producto = ? AND Id_Usuario = ?");
            $consulta->execute([$idProducto, $this->idCliente]);
            $producto['miResena'] = $consulta->fetch() ?: null;
            $producto['puedeResenar'] = self::haComprado($this->conexion, $this->idCliente, $idProducto);
        }

        $consulta = $this->conexion->prepare("SELECT " . $this->columnasTarjeta() . " FROM Productos p JOIN Tiendas t ON t.Id_Tienda = p.Id_Tienda
            WHERE p.Id_Tienda = ? AND p.Id_Producto <> ? AND p.Activo = 1 ORDER BY p.Id_Producto DESC LIMIT 4");
        $consulta->execute([$producto['Id_Tienda'], $idProducto]);
        $producto['relacionados'] = $consulta->fetchAll();

        return $producto;
    }

    public static function haComprado($conexion, $idUsuario, $idProducto)
    {
        $consulta = $conexion->prepare("SELECT EXISTS(
            SELECT 1 FROM HistorialVentas v
            JOIN FacturasPorTienda ft ON ft.Id_FacturaTienda = v.Id_FacturaTienda
            JOIN Facturas f ON f.Id_Factura = ft.Id_FacturaUniversal
            JOIN DetallesCarrito d ON d.Id_Carrito = f.Id_Carrito
            WHERE v.Id_Usuario = ? AND v.Estado = 'Finalizado' AND d.Id_Producto = ?)");
        $consulta->execute([$idUsuario, $idProducto]);
        return (bool)$consulta->fetchColumn();
    }
}
