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