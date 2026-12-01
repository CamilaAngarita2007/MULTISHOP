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