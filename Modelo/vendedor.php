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

    /* ---------- Productos ---------- */

    public function productos()
    {
        $consulta = $this->conexion->prepare("SELECT p.*, " . SQL_PRECIO_VIGENTE . " AS Precio_Vigente, " . SQL_REBAJA_VIGENTE . " AS En_Oferta
            FROM Productos p WHERE p.Id_Tienda = ? AND p.Activo = 1 ORDER BY p.Id_Producto DESC");
        $consulta->execute([$this->idTienda()]);
        return $consulta->fetchAll();
    }

    private function productoPropio($idProducto)
    {
        $consulta = $this->conexion->prepare("SELECT * FROM Productos WHERE Id_Producto = ? AND Id_Tienda = ? AND Activo = 1");
        $consulta->execute([$idProducto, $this->idTienda()]);
        $producto = $consulta->fetch();
        if (!$producto) throw new Exception("El producto no existe.", 404);
        return $producto;
    }

    public function producto($idProducto)
    {
        $producto = $this->productoPropio($idProducto);
        $consulta = $this->conexion->prepare("SELECT Id_ProductoImagen, Imagen FROM ProductoImagenes WHERE Id_Producto = ? ORDER BY Orden");
        $consulta->execute([$idProducto]);
        $producto['imagenes'] = $consulta->fetchAll();
        $consulta = $this->conexion->prepare("SELECT Id_ColorProducto, Nombre_Color, Color_Hex, Imagen FROM ColoresProducto WHERE Id_Producto = ? ORDER BY Id_ColorProducto");
        $consulta->execute([$idProducto]);
        $producto['colores'] = $consulta->fetchAll();
        return $producto;
    }

    public function guardarProducto($datos, $archivos)
    {
        $id = entero($datos, 'idProducto');
        $nombre = texto($datos, 'nombre', 150);
        $precio = decimalONulo($datos, 'precio');
        $stock = entero($datos, 'stock', -1);
        if ($nombre === '') throw new Exception("El nombre del producto es obligatorio.", 400);
        if ($precio === null || $precio <= 0) throw new Exception("El precio debe ser mayor que cero.", 400);
        if ($stock < 0) throw new Exception("El stock no puede ser negativo.", 400);

        $rebaja = !empty($datos['rebaja']) && $datos['rebaja'] !== 'false';
        $precioRebajado = $rebaja ? decimalONulo($datos, 'precioRebajado') : null;
        $inicio = $rebaja ? fechaONula($datos, 'inicioRebaja') : null;
        $fin = $rebaja ? fechaONula($datos, 'finRebaja') : null;
        if ($rebaja) {
            if ($precioRebajado === null || $precioRebajado <= 0) throw new Exception("Indica el precio rebajado.", 400);
            if ($precioRebajado >= $precio) throw new Exception("El precio rebajado debe ser menor que el precio normal.", 400);
            if ($inicio && $fin && $fin < $inicio) throw new Exception("La rebaja no puede terminar antes de empezar.", 400);
        }
        $variantes = !empty($datos['variantes']) && $datos['variantes'] !== 'false';
        $tallas = $variantes ? implode(',', array_filter(array_map('trim', explode(',', texto($datos, 'tallas', 300))))) : null;
        $colores = $variantes ? json_decode((string)($datos['colores'] ?? '[]'), true) : [];
        if (!is_array($colores)) $colores = [];

        $pdo = $this->conexion;
        $nuevasRutas = [];
        try {
            $imagen = guardarArchivo($archivos['imagen'] ?? null, 'productos');
            if ($imagen) $nuevasRutas[] = $imagen;
            $pdo->beginTransaction();
            $valores = [$nombre, texto($datos, 'descripcion', 1000) ?: null, $precio, $stock, texto($datos, 'variante', 100) ?: null,
                $rebaja ? 1 : 0, $precioRebajado, $inicio, $fin, $variantes ? 1 : 0, $tallas ?: null];
            if ($id > 0) {
                $this->productoPropio($id);
                $pdo->prepare("UPDATE Productos SET Nombre_Producto = ?, Descripcion = ?, Precio = ?, Stock = ?, Variante = ?, Rebaja_Temporal = ?, Precio_Rebajado = ?,
                    Fecha_Inicio_Rebaja = ?, Fecha_Fin_Rebaja = ?, Tiene_Variantes = ?, Tallas_Disponibles = ?, Imagen = COALESCE(?, Imagen) WHERE Id_Producto = ?")
                    ->execute(array_merge($valores, [$imagen, $id]));
            } else {
                $pdo->prepare("INSERT INTO Productos (Nombre_Producto, Descripcion, Precio, Stock, Variante, Rebaja_Temporal, Precio_Rebajado, Fecha_Inicio_Rebaja,
                    Fecha_Fin_Rebaja, Tiene_Variantes, Tallas_Disponibles, Imagen, Id_Tienda, Activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)")
                    ->execute(array_merge($valores, [$imagen, $this->idTienda()]));
                $id = (int)$pdo->lastInsertId();
            }

            // Galería: se quitan las fotos marcadas y se suman las nuevas hasta el tope.
            $quitar = array_map('intval', json_decode((string)($datos['eliminarImagenes'] ?? '[]'), true) ?: []);
            $aBorrar = [];
            if ($quitar) {
                $marcas = implode(',', array_fill(0, count($quitar), '?'));
                $consulta = $pdo->prepare("SELECT Imagen FROM ProductoImagenes WHERE Id_Producto = ? AND Id_ProductoImagen IN ($marcas)");
                $consulta->execute(array_merge([$id], $quitar));
                $aBorrar = $consulta->fetchAll(PDO::FETCH_COLUMN);
                $pdo->prepare("DELETE FROM ProductoImagenes WHERE Id_Producto = ? AND Id_ProductoImagen IN ($marcas)")->execute(array_merge([$id], $quitar));
            }
            $consulta = $pdo->prepare("SELECT COUNT(*), COALESCE(MAX(Orden), 0) FROM ProductoImagenes WHERE Id_Producto = ?");
            $consulta->execute([$id]);
            [$actuales, $orden] = $consulta->fetch(PDO::FETCH_NUM);
            $cupo = self::MAX_IMAGENES_ADICIONALES - (int)$actuales;
            $adicionales = $archivos['adicionales'] ?? null;
            if ($adicionales && is_array($adicionales['name'])) {
                for ($i = 0; $i < count($adicionales['name']) && $cupo > 0; $i++) {
                    $archivo = ['name' => $adicionales['name'][$i], 'type' => $adicionales['type'][$i], 'tmp_name' => $adicionales['tmp_name'][$i],
                        'error' => $adicionales['error'][$i], 'size' => $adicionales['size'][$i]];
                    $ruta = guardarArchivo($archivo, 'productos');
                    if (!$ruta) continue;
                    $nuevasRutas[] = $ruta;
                    $pdo->prepare("INSERT INTO ProductoImagenes (Id_Producto, Imagen, Orden) VALUES (?, ?, ?)")->execute([$id, $ruta, ++$orden]);
                    $cupo--;
                }
            }

            // Colores: se conservan los que siguen en el formulario, se agregan los nuevos y se borran los demás.
            $conservados = [];
            foreach ($colores as $indice => $color) {
                $nombreColor = mb_substr(trim((string)($color['nombre'] ?? '')), 0, 50);
                if ($nombreColor === '') continue;
                $hex = preg_match('/^#[0-9A-Fa-f]{6}$/', $color['hex'] ?? '') ? strtoupper($color['hex']) : null;
                $foto = guardarArchivo($archivos["colorImagen_$indice"] ?? null, 'productos-color');
                if ($foto) $nuevasRutas[] = $foto;
                $idColor = (int)($color['id'] ?? 0);
                if ($idColor > 0) {
                    $actualizado = $pdo->prepare("UPDATE ColoresProducto SET Nombre_Color = ?, Color_Hex = ?, Imagen = COALESCE(?, Imagen) WHERE Id_ColorProducto = ? AND Id_Producto = ?");
                    $actualizado->execute([$nombreColor, $hex, $foto, $idColor, $id]);
                    $conservados[] = $idColor;
                } else {
                    $pdo->prepare("INSERT INTO ColoresProducto (Id_Producto, Nombre_Color, Color_Hex, Imagen) VALUES (?, ?, ?, ?)")->execute([$id, $nombreColor, $hex, $foto]);
                    $conservados[] = (int)$pdo->lastInsertId();
                }
            }
            $sql = "DELETE FROM ColoresProducto WHERE Id_Producto = ?" . ($conservados ? " AND Id_ColorProducto NOT IN (" . implode(',', $conservados) . ")" : "");
            $pdo->prepare($sql)->execute([$id]);

            $pdo->commit();
            foreach ($aBorrar as $ruta) eliminarArchivo($ruta);
            return $id;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($nuevasRutas as $ruta) eliminarArchivo($ruta);
            throw $e;
        }
    }

    /* Si el producto ya está en algún carrito o pedido, se oculta del catálogo para no romper esas facturas. */
    public function eliminarProducto($idProducto)
    {
        $this->productoPropio($idProducto);
        $consulta = $this->conexion->prepare("SELECT COUNT(*) FROM DetallesCarrito WHERE Id_Producto = ?");
        $consulta->execute([$idProducto]);
        if ($consulta->fetchColumn() > 0) {
            $this->conexion->prepare("UPDATE Productos SET Activo = 0 WHERE Id_Producto = ?")->execute([$idProducto]);
            $this->conexion->prepare("DELETE FROM Favoritos WHERE Id_Producto = ?")->execute([$idProducto]);
        } else {
            $this->conexion->prepare("DELETE FROM Productos WHERE Id_Producto = ?")->execute([$idProducto]);
        }
    }

    /* ---------- Avisos ---------- */

    public function avisos()
    {
        $consulta = $this->conexion->prepare("SELECT * FROM Avisos WHERE Id_Tienda = ? ORDER BY Fecha_Publicacion DESC");
        $consulta->execute([$this->idTienda()]);
        return $consulta->fetchAll();
    }

    /* Un aviso de imagen solo puede ser un archivo subido y validado, nunca un enlace cualquiera. */
    public function crearAviso($tipo, $textoAviso, $archivo)
    {
        if ($tipo === 'Imagen') {
            $contenido = guardarArchivo($archivo, 'avisos');
            if (!$contenido) throw new Exception("Sube la imagen del aviso.", 400);
        } else {
            $tipo = 'Texto';
            $contenido = $textoAviso;
            if ($contenido === '') throw new Exception("Escribe el texto del aviso.", 400);
        }
        $this->conexion->prepare("INSERT INTO Avisos (Id_Tienda, Tipo, Contenido, Fecha_Publicacion) VALUES (?, ?, ?, ?)")
            ->execute([$this->idTienda(), $tipo, $contenido, ahora()]);
    }

    public function eliminarAviso($idAviso)
    {
        $consulta = $this->conexion->prepare("SELECT * FROM Avisos WHERE Id_Aviso = ? AND Id_Tienda = ?");
        $consulta->execute([$idAviso, $this->idTienda()]);
        $aviso = $consulta->fetch();
        if ($aviso) {
            $this->conexion->prepare("DELETE FROM Avisos WHERE Id_Aviso = ?")->execute([$idAviso]);
            if ($aviso['Tipo'] === 'Imagen') eliminarArchivo($aviso['Contenido']);
        }
    }

    /* ---------- PQRS y calificaciones ---------- */

    public function pqrs()
    {
        $consulta = $this->conexion->prepare("SELECT q.*, u.Nombre, u.Apellido, u.Correo FROM Pqrs q JOIN Usuarios u ON u.Id_Usuario = q.Id_Usuario
            WHERE q.Id_Tienda = ? ORDER BY q.Estado = 'Pendiente' DESC, q.Fecha DESC");
        $consulta->execute([$this->idTienda()]);
        return $consulta->fetchAll();
    }

    public function responderPqrs($idPqrs, $respuesta)
    {
        if ($respuesta === '') throw new Exception("Escribe la respuesta.", 400);
        $consulta = $this->conexion->prepare("SELECT * FROM Pqrs WHERE Id_PQRS = ? AND Id_Tienda = ?");
        $consulta->execute([$idPqrs, $this->idTienda()]);
        $pqrs = $consulta->fetch();
        if (!$pqrs) throw new Exception("La PQRS no existe.", 404);
        $this->conexion->prepare("UPDATE Pqrs SET Respuesta = ?, Estado = 'Respondida' WHERE Id_PQRS = ?")->execute([$respuesta, $idPqrs]);
        notificar($this->idUsuario, $pqrs['Id_Usuario'], "Tu PQRS fue respondida",
            "{$this->tienda['Nombre_Tienda']} respondió tu " . mb_strtolower($pqrs['Tipo']) . ": $respuesta");
    }

    public function calificaciones()
    {
        $consulta = $this->conexion->prepare("SELECT c.Puntuacion, c.Comentario, c.Fecha, u.Nombre, u.Apellido FROM Calificaciones c
            JOIN Usuarios u ON u.Id_Usuario = c.Id_Usuario WHERE c.Id_Tienda = ? ORDER BY c.Fecha DESC");
        $consulta->execute([$this->idTienda()]);
        $lista = $consulta->fetchAll();
        foreach ($lista as &$c) {
            $c['Nombre'] = nombreVisible($c['Nombre'], $c['Apellido']);
            unset($c['Apellido']);
        }
        return $lista;
    }

    /* ---------- Ventas y seguimiento ---------- */

    public function ventas()
    {
        $consulta = $this->conexion->prepare("SELECT v.*, u.Nombre, u.Apellido, u.Telefono, f.Id_Factura, f.Tipo_Entrega, f.Direccion_Entrega, f.Nombre_Destinatario,
                f.Telefono_Contacto, ft.Metodo_Pago, ft.Comprobante_QR, ft.Descuento, ft.Subtotal, c.Codigo AS Codigo_Cupon, f.Id_Carrito
            FROM HistorialVentas v JOIN Usuarios u ON u.Id_Usuario = v.Id_Usuario
            LEFT JOIN FacturasPorTienda ft ON ft.Id_FacturaTienda = v.Id_FacturaTienda
            LEFT JOIN Facturas f ON f.Id_Factura = ft.Id_FacturaUniversal
            LEFT JOIN Cupones c ON c.Id_cupones = ft.Id_Cupon
            WHERE v.Id_Tienda = ? ORDER BY v.Fecha DESC");
        $consulta->execute([$this->idTienda()]);
        $ventas = $consulta->fetchAll();
        $productos = $this->conexion->prepare("SELECT d.Cantidad, d.Talla_Seleccionada, d.Color_Seleccionado, p.Nombre_Producto
            FROM DetallesCarrito d JOIN Productos p ON p.Id_Producto = d.Id_Producto WHERE d.Id_Carrito = ? AND p.Id_Tienda = ?");
        foreach ($ventas as &$v) {
            $v['productos'] = [];
            if ($v['Id_Carrito']) {
                $productos->execute([$v['Id_Carrito'], $this->idTienda()]);
                $v['productos'] = $productos->fetchAll();
            }
            $abierta = !in_array($v['Estado'], [VENTA_FINALIZADO, VENTA_CANCELADA], true);
            $v['siguientes'] = $abierta ? siguientesEnvio($v['Tipo_Entrega'] ?: ENTREGA_DOMICILIO_PROPIO, $v['Estado_Envio']) : [];
            $v['puedeCancelar'] = $abierta;
            unset($v['Id_Carrito']);
        }
        return $ventas;
    }

    private function ventaPropia($idVenta)
    {
        $consulta = $this->conexion->prepare("SELECT v.*, f.Tipo_Entrega, f.Id_Factura, f.Id_Carrito FROM HistorialVentas v
            LEFT JOIN FacturasPorTienda ft ON ft.Id_FacturaTienda = v.Id_FacturaTienda LEFT JOIN Facturas f ON f.Id_Factura = ft.Id_FacturaUniversal
            WHERE v.Id_Venta = ? AND v.Id_Tienda = ?");
        $consulta->execute([$idVenta, $this->idTienda()]);
        $venta = $consulta->fetch();
        if (!$venta) throw new Exception("La venta no existe.", 404);
        if (in_array($venta['Estado'], [VENTA_FINALIZADO, VENTA_CANCELADA], true)) {
            throw new Exception("Esta venta ya terminó: no se puede modificar.", 409);
        }
        return $venta;
    }

    /* Solo el vendedor avanza la etapa del pedido; el cliente la ve en su línea de tiempo. */
    public function cambiarEstadoEnvio($idVenta, $estado)
    {
        $venta = $this->ventaPropia($idVenta);
        if (!in_array($estado, siguientesEnvio($venta['Tipo_Entrega'] ?: ENTREGA_DOMICILIO_PROPIO, $venta['Estado_Envio']), true)) {
            throw new Exception("Ese cambio no es válido: el seguimiento solo avanza a una etapa posterior.", 400);
        }
        $ahora = ahora();
        $pdo = $this->conexion;
        $pdo->beginTransaction();
        $cambio = $pdo->prepare("UPDATE HistorialVentas SET Estado_Envio = ?, Fecha_Estado_Envio = ? WHERE Id_Venta = ? AND Estado_Envio = ? AND Estado NOT IN ('Cancelada', 'Finalizado')");
        $cambio->execute([$estado, $ahora, $idVenta, $venta['Estado_Envio']]);
        if ($cambio->rowCount() === 0) {
            $pdo->rollBack();
            throw new Exception("El pedido cambió mientras lo editabas. Revisa su estado actual.", 409);
        }
        $pdo->prepare("INSERT INTO HistorialEstadosEnvio (Id_Venta, Estado, Fecha) VALUES (?, ?, ?)")->execute([$idVenta, $estado, $ahora]);
        $pdo->commit();
        [$asunto, $mensaje] = avisoEnvio($estado, $this->tienda['Nombre_Tienda'], $this->tienda['Direccion'], $estado === 'Entregado');
        notificar($this->idUsuario, $venta['Id_Usuario'], $asunto, $mensaje);
        return "Pedido actualizado: $estado. Avisamos al cliente.";
    }

    /* Cancelar repone el stock de esta tienda, libera el cupón y ajusta el total de la factura, todo en bloque. */
    public function cancelarVenta($idVenta, $motivo)
    {
        $venta = $this->ventaPropia($idVenta);
        $pdo = $this->conexion;
        $pdo->beginTransaction();
        try {
            $cancelada = $pdo->prepare("UPDATE HistorialVentas SET Estado = 'Cancelada' WHERE Id_Venta = ? AND Estado NOT IN ('Finalizado', 'Cancelada')");
            $cancelada->execute([$idVenta]);
            if ($cancelada->rowCount() === 0) throw new Exception("Esta venta ya no se puede cancelar.", 409);
            if ($venta['Id_FacturaTienda']) {
                $pdo->prepare("DELETE FROM CuponesUso WHERE Id_FacturaTienda = ?")->execute([$venta['Id_FacturaTienda']]);
            }
            if ($venta['Id_Carrito']) {
                $pdo->prepare("UPDATE Productos p JOIN (SELECT d.Id_Producto, SUM(d.Cantidad) AS N FROM DetallesCarrito d JOIN Productos x ON x.Id_Producto = d.Id_Producto
                        WHERE d.Id_Carrito = ? AND x.Id_Tienda = ? GROUP BY d.Id_Producto) dev ON dev.Id_Producto = p.Id_Producto SET p.Stock = p.Stock + dev.N")
                    ->execute([$venta['Id_Carrito'], $this->idTienda()]);
            }
            if ($venta['Id_Factura']) {
                $pdo->prepare("UPDATE Facturas SET Total = (SELECT COALESCE(SUM(v.Total), 0) FROM HistorialVentas v JOIN FacturasPorTienda ft ON ft.Id_FacturaTienda = v.Id_FacturaTienda
                        WHERE ft.Id_FacturaUniversal = ? AND v.Estado <> 'Cancelada') WHERE Id_Factura = ?")->execute([$venta['Id_Factura'], $venta['Id_Factura']]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $texto = $motivo !== '' ? " Motivo: $motivo." : "";
        notificar($this->idUsuario, $venta['Id_Usuario'], "Tu pedido fue cancelado",
            "La tienda {$this->tienda['Nombre_Tienda']} canceló tu pedido del " . date('d/m/Y', strtotime($venta['Fecha'])) . " por " . pesos($venta['Total']) .
            ".$texto Si ya habías pagado, contacta a la tienda o radica una PQRS.");
        return "Cancelaste la venta y notificamos al cliente.";
    }
    
  /* ---------- Panel de control ---------- */

    public function panel($desde, $hasta)
    {
        $id = $this->idTienda();
        $hoy = date('Y-m-d');
        $fin = $hasta && $hasta <= $hoy ? $hasta : $hoy;
        $inicio = $desde ?: date('Y-m-d', strtotime("$fin -29 days"));
        if ($inicio > $fin) [$inicio, $fin] = [$fin, $inicio];
        if ((strtotime($fin) - strtotime($inicio)) / 86400 + 1 > 366) $inicio = date('Y-m-d', strtotime("$fin -365 days"));
        $rango = "v.Id_Tienda = ? AND v.Fecha >= ? AND v.Fecha < DATE_ADD(?, INTERVAL 1 DAY)";
        $p = [$id, $inicio, $fin];
        $uno = function ($sql, $parametros) {
            $c = $this->conexion->prepare($sql);
            $c->execute($parametros);
            return $c;
        };

        $totales = $uno("SELECT COALESCE(SUM(CASE WHEN v.Estado <> 'Cancelada' THEN v.Total END), 0) AS Ventas, SUM(v.Estado <> 'Cancelada') AS Pedidos,
                SUM(v.Estado = 'Cancelada') AS Cancelados, COALESCE(SUM(CASE WHEN v.Estado = 'Finalizado' THEN v.Total END), 0) AS Cobrado
            FROM HistorialVentas v WHERE $rango", $p)->fetch();

        $porDiaBd = $uno("SELECT DATE(v.Fecha) AS Dia, SUM(v.Total) AS Total, COUNT(*) AS Pedidos FROM HistorialVentas v
            WHERE $rango AND v.Estado <> 'Cancelada' GROUP BY DATE(v.Fecha)", $p)->fetchAll(PDO::FETCH_UNIQUE);
        $porDia = [];
        for ($d = $inicio; $d <= $fin; $d = date('Y-m-d', strtotime("$d +1 day"))) {
            $porDia[] = ['fecha' => $d, 'etiqueta' => date('d/m', strtotime($d)), 'total' => (float)($porDiaBd[$d]['Total'] ?? 0), 'pedidos' => (int)($porDiaBd[$d]['Pedidos'] ?? 0)];
        }

        $top = $uno("SELECT p.Nombre_Producto AS nombre, SUM(d.Cantidad) AS unidades, SUM(d.Subtotal) AS ingresos
            FROM HistorialVentas v JOIN FacturasPorTienda ft ON ft.Id_FacturaTienda = v.Id_FacturaTienda JOIN Facturas f ON f.Id_Factura = ft.Id_FacturaUniversal
            JOIN DetallesCarrito d ON d.Id_Carrito = f.Id_Carrito JOIN Productos p ON p.Id_Producto = d.Id_Producto
            WHERE $rango AND v.Estado <> 'Cancelada' AND p.Id_Tienda = ? GROUP BY p.Id_Producto ORDER BY unidades DESC, ingresos DESC LIMIT 5", array_merge($p, [$id]))->fetchAll();
        $unidades = array_sum(array_column($top, 'unidades'));

        $pedidos = (int)$totales['Pedidos'];
        return [
            'desde' => $inicio, 'hasta' => $fin,
            'ventasTotales' => (float)$totales['Ventas'], 'pedidos' => $pedidos, 'cancelados' => (int)$totales['Cancelados'],
            'cobrado' => (float)$totales['Cobrado'], 'ticketPromedio' => $pedidos ? round($totales['Ventas'] / $pedidos) : 0,
            'unidadesTop' => (int)$unidades,
            'porDia' => $porDia,
            'topProductos' => $top,
            'porEstado' => $uno("SELECT v.Estado AS nombre, COUNT(*) AS pedidos, SUM(v.Total) AS total FROM HistorialVentas v WHERE $rango GROUP BY v.Estado ORDER BY pedidos DESC", $p)->fetchAll(),
            'porMetodo' => $uno("SELECT ft.Metodo_Pago AS nombre, COUNT(*) AS pedidos, SUM(v.Total) AS total FROM HistorialVentas v
                JOIN FacturasPorTienda ft ON ft.Id_FacturaTienda = v.Id_FacturaTienda WHERE $rango AND v.Estado <> 'Cancelada' GROUP BY ft.Metodo_Pago ORDER BY total DESC", $p)->fetchAll(),
            'valorInventario' => (float)$uno("SELECT COALESCE(SUM(Precio * Stock), 0) FROM Productos WHERE Id_Tienda = ? AND Activo = 1", [$id])->fetchColumn(),
            'bajoStock' => $uno("SELECT Id_Producto, Nombre_Producto, Stock FROM Productos WHERE Id_Tienda = ? AND Activo = 1 AND Stock <= 5 ORDER BY Stock", [$id])->fetchAll(),
            'clientesFrecuentes' => $uno("SELECT u.Nombre, u.Apellido, COUNT(*) AS compras, SUM(v.Total) AS total FROM HistorialVentas v JOIN Usuarios u ON u.Id_Usuario = v.Id_Usuario
                WHERE v.Id_Tienda = ? AND v.Estado <> 'Cancelada' GROUP BY v.Id_Usuario ORDER BY compras DESC LIMIT 5", [$id])->fetchAll()
        ];
    }

    /* ---------- Membresía (solo existe el primer mes gratis; el pago queda pendiente por decisión del equipo) ---------- */

    public function membresias()
    {
        $consulta = $this->conexion->prepare("SELECT * FROM MembresiasVendedor WHERE Id_Tienda = ? ORDER BY Fecha_Inicio_Membresia DESC");
        $consulta->execute([$this->idTienda()]);
        return $consulta->fetchAll();
    }

    public function activarMesGratis()
    {
        if ($this->membresias()) throw new Exception("Ya usaste tu mes gratis o tienes una membresía activa.", 409);
        $this->conexion->prepare("INSERT INTO MembresiasVendedor (Id_Tienda, Fecha_Inicio_Membresia, Fecha_Fin_Membresia, Estado, Valor_Pagado) VALUES (?, ?, ?, 'Activa', 0)")
            ->execute([$this->idTienda(), ahora(), date('Y-m-d H:i:s', strtotime('+1 month'))]);
    }
}
