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