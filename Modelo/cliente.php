<?php
require_once __DIR__ . '/utilidades.php';
require_once __DIR__ . '/Catalogo.php';

/* Favoritos, reseñas de producto, calificación de tiendas y PQRS del cliente. */
class cliente
{
    private $conexion;
    private $idUsuario;

    public function __construct($idUsuario)
    {
        $this->conexion = conexionBD();
        $this->idUsuario = (int)$idUsuario;
    }

    public function favoritos()
    {
        $consulta = $this->conexion->prepare("SELECT p.Id_Producto, p.Id_Tienda, p.Nombre_Producto, p.Descripcion, p.Precio, p.Stock, p.Imagen, p.Tiene_Variantes,
                " . SQL_PRECIO_VIGENTE . " AS Precio_Vigente, " . SQL_REBAJA_VIGENTE . " AS En_Oferta, t.Nombre_Tienda, t.Logo AS Logo_Tienda,
                (SELECT AVG(cp.Puntuacion) FROM CalificacionesProducto cp WHERE cp.Id_Producto = p.Id_Producto) AS Promedio,
                (SELECT COUNT(*) FROM CalificacionesProducto cp WHERE cp.Id_Producto = p.Id_Producto) AS Total_Resenas, 1 AS Es_Favorito
            FROM Favoritos f JOIN Productos p ON p.Id_Producto = f.Id_Producto JOIN Tiendas t ON t.Id_Tienda = p.Id_Tienda
            WHERE f.Id_Usuario = ? AND p.Activo = 1 ORDER BY f.Fecha DESC");
        $consulta->execute([$this->idUsuario]);
        return $consulta->fetchAll();
    }

    public function alternarFavorito($idProducto)
    {
        $borrado = $this->conexion->prepare("DELETE FROM Favoritos WHERE Id_Producto = ? AND Id_Usuario = ?");
        $borrado->execute([$idProducto, $this->idUsuario]);
        if ($borrado->rowCount() > 0) {
            return false;
        }
        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Productos WHERE Id_Producto = ? AND Activo = 1");
        $consulta->execute([$idProducto]);
        if (!$consulta->fetchColumn()) throw new Exception("El producto no existe.", 404);
        $this->conexion->prepare("INSERT INTO Favoritos (Id_Usuario, Id_Producto, Fecha) VALUES (?, ?, ?)")->execute([$this->idUsuario, $idProducto, ahora()]);
        return true;
    }

    private function validarOpinion($puntuacion, $comentario)
    {
        if ($puntuacion < 1 || $puntuacion > 5) throw new Exception("Elige una puntuación de 1 a 5 estrellas.", 400);
        if (mb_strlen($comentario) > 500) throw new Exception("El comentario no puede pasar de 500 caracteres.", 400);
        if ($comentario !== '' && contienePalabraProhibida($comentario)) {
            throw new Exception("Tu comentario contiene lenguaje ofensivo. Escríbelo de nuevo de forma respetuosa.", 400);
        }
    }

    /* Solo opina quien ya recibió el producto; una reseña por producto (se puede editar o borrar). */
    public function guardarResena($idProducto, $puntuacion, $comentario)
    {
        if (!catalogo::haComprado($this->conexion, $this->idUsuario, $idProducto)) {
            throw new Exception("Solo puedes opinar sobre productos que ya recibiste.", 403);
        }
        $this->validarOpinion($puntuacion, $comentario);
        $this->conexion->prepare("INSERT INTO CalificacionesProducto (Id_Usuario, Id_Producto, Puntuacion, Comentario, Fecha) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE Puntuacion = VALUES(Puntuacion), Comentario = VALUES(Comentario), Fecha = VALUES(Fecha)")
            ->execute([$this->idUsuario, $idProducto, $puntuacion, $comentario === '' ? null : $comentario, ahora()]);
    }

    public function eliminarResena($idProducto)
    {
        $this->conexion->prepare("DELETE FROM CalificacionesProducto WHERE Id_Producto = ? AND Id_Usuario = ?")->execute([$idProducto, $this->idUsuario]);
    }

    public function calificarTienda($idTienda, $puntuacion, $comentario)
    {
        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Tiendas WHERE Id_Tienda = ? AND Estado = 'Activa'");
        $consulta->execute([$idTienda]);
        if (!$consulta->fetchColumn()) throw new Exception("La tienda no existe.", 404);
        $this->validarOpinion($puntuacion, $comentario);

        $consulta = $this->conexion->prepare("SELECT Id_Calificacion FROM Calificaciones WHERE Id_Tienda = ? AND Id_Usuario = ?");
        $consulta->execute([$idTienda, $this->idUsuario]);
        $existente = $consulta->fetchColumn();
        $comentario = $comentario === '' ? null : $comentario;
        if ($existente) {
            $this->conexion->prepare("UPDATE Calificaciones SET Puntuacion = ?, Comentario = ?, Fecha = ? WHERE Id_Calificacion = ?")
                ->execute([$puntuacion, $comentario, ahora(), $existente]);
        } else {
            $this->conexion->prepare("INSERT INTO Calificaciones (Id_Usuario, Id_Tienda, Puntuacion, Comentario, Fecha) VALUES (?, ?, ?, ?, ?)")
                ->execute([$this->idUsuario, $idTienda, $puntuacion, $comentario, ahora()]);
        }
    }

    public function eliminarCalificacion($idTienda)
    {
        $this->conexion->prepare("DELETE FROM Calificaciones WHERE Id_Tienda = ? AND Id_Usuario = ?")->execute([$idTienda, $this->idUsuario]);
    }

    public function pqrs()
    {
        $consulta = $this->conexion->prepare("SELECT q.Id_PQRS, q.Tipo, q.Descripcion, q.Respuesta, q.Estado, q.Fecha, t.Nombre_Tienda
            FROM Pqrs q LEFT JOIN Tiendas t ON t.Id_Tienda = q.Id_Tienda WHERE q.Id_Usuario = ? ORDER BY q.Fecha DESC");
        $consulta->execute([$this->idUsuario]);
        return $consulta->fetchAll();
    }

    public function crearPqrs($idTienda, $tipo, $descripcion)
    {
        if (!in_array($tipo, ['Peticion', 'Queja', 'Reclamo', 'Sugerencia'], true)) throw new Exception("Elige un tipo de solicitud válido.", 400);
        if (mb_strlen($descripcion) < 10) throw new Exception("Describe tu solicitud con al menos 10 caracteres.", 400);
        if ($idTienda) {
            $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM Tiendas WHERE Id_Tienda = ?");
            $consulta->execute([$idTienda]);
            if (!$consulta->fetchColumn()) throw new Exception("La tienda indicada no existe.", 400);
        }
        $this->conexion->prepare("INSERT INTO Pqrs (Id_Usuario, Id_Tienda, Tipo, Descripcion, Estado, Fecha) VALUES (?, ?, ?, ?, 'Pendiente', ?)")
            ->execute([$this->idUsuario, $idTienda ?: null, $tipo, $descripcion, ahora()]);
    }

    public function tiendasParaPqrs()
    {
        return $this->conexion->query("SELECT Id_Tienda, Nombre_Tienda FROM Tiendas WHERE Estado = 'Activa' ORDER BY Nombre_Tienda")->fetchAll();
    }
}
