/* Panel del vendedor: resumen, productos, ventas, avisos, PQRS, calificaciones y membresía.
   Cada vista llama a la función de su página según el atributo data-pagina del <body>. */

const PAGINAS_VENDEDOR = {
    resumen: cargarResumen,
    productos: cargarProductos,
    ventas: cargarVentas,
    avisos: cargarAvisos,
    pqrs: cargarPqrsVendedor,
    calificaciones: cargarCalificaciones,
    membresia: cargarMembresia
};

document.addEventListener("DOMContentLoaded", async () => {
    if (!await iniciarPanel("vendedor")) return;
    PAGINAS_VENDEDOR[document.body.dataset.pagina]?.();
});

function stat(valor, etiqueta, enlace) {
    return enlace ? `<a class="ms-card ms-stat" href="${enlace}"><span class="valor">${valor}</span><span class="etiqueta">${etiqueta}</span></a>`
        : `<div class="ms-card ms-stat"><span class="valor">${valor}</span><span class="etiqueta">${etiqueta}</span></div>`;
}

async function cargarResumen() {
    const resultado = await api("apiVendedor.php?accion=resumen");
    if (!resultado.ok) return avisar(resultado.message, "error");
    const r = resultado.data;
    document.getElementById("cabTienda").innerHTML = `<img src="${rutaImagen(r.tienda.Logo)}" alt="">
        <div><h1>${escaparHtml(r.tienda.Nombre_Tienda)}</h1><p class="text-muted mb-0">Así va tu tienda hoy.</p></div>`;
    document.getElementById("verTienda").href = `tienda.html?id=${r.tienda.Id_Tienda}`;
    document.getElementById("cifras").innerHTML = stat(r.productos, "Productos publicados", "vendedorProductos.html") +
        stat(r.ventasAbiertas, "Pedidos por atender", "vendedorVentas.html") + stat(pesos(r.ganancias), "Ventas finalizadas", "vendedorPanel.html") +
        stat(r.pqrsPendientes, "PQRS pendientes", "vendedorPqrs.html");
    const m = r.membresia;
    const vigente = m && new Date(m.Fecha_Fin_Membresia.replace(" ", "T")) > new Date();
    document.getElementById("membresia").innerHTML = m
        ? `<span>Membresía ${vigente ? "activa" : "vencida"} hasta el <b>${fecha(m.Fecha_Fin_Membresia)}</b>.</span>`
        : `<span>Aún no activas tu membresía. <a href="vendedorMembresia.html">Activa tu primer mes gratis</a>.</span>`;
    document.getElementById("membresia").className = "alert " + (vigente ? "alert-success" : "alert-warning");
}

async function cargarProductos() {
    const resultado = await api("apiVendedor.php?accion=productos");
    if (!resultado.ok) return avisar(resultado.message, "error");
    const lista = document.getElementById("listaProductos");
    lista.innerHTML = resultado.data.length ? `<div class="ms-card pn-tabla"><table class="table pn-apilable">
        <thead><tr><th>Producto</th><th class="num">Precio</th><th class="num">Stock</th><th>Estado</th><th class="num">Acciones</th></tr></thead>
        <tbody>${resultado.data.map(p => `<tr>
            <td class="principal"><div class="pn-celda-prod"><img class="pn-thumb" src="${rutaImagen(p.Imagen)}" alt=""><span>${escaparHtml(p.Nombre_Producto)}
                ${Number(p.Tiene_Variantes) ? '<span class="sec">Con tallas o colores</span>' : ""}</span></div></td>
            <td class="num" data-label="Precio">${precioHtml(p.Precio_Vigente, p.Precio, Number(p.En_Oferta) === 1)}</td>
            <td class="num" data-label="Stock">${Number(p.Stock) <= 5 ? `<span class="badge ${Number(p.Stock) === 0 ? "bg-danger" : "bg-warning"}">${p.Stock}</span>` : p.Stock}</td>
            <td data-label="Estado">${Number(p.En_Oferta) ? '<span class="badge bg-danger">En oferta</span>' : '<span class="badge bg-secondary">Normal</span>'}</td>
            <td class="sin-etiqueta"><div class="acciones">
                <a class="btn btn-sm btn-soft" href="producto.html?id=${p.Id_Producto}" aria-label="Ver ${escaparHtml(p.Nombre_Producto)}"><i class="bi bi-eye"></i></a>
                <a class="btn btn-sm btn-outline-ms" href="vendedorProducto.html?id=${p.Id_Producto}"><i class="bi bi-pencil"></i>Editar</a>
                <button class="btn btn-sm btn-outline-danger btn-icono" data-eliminar="${p.Id_Producto}" data-nombre="${escaparHtml(p.Nombre_Producto)}" aria-label="Eliminar ${escaparHtml(p.Nombre_Producto)}"><i class="bi bi-trash3"></i></button>
            </div></td></tr>`).join("")}</tbody></table></div>`
        : vacio("bi-box-seam", "Aún no has publicado productos", "Publica tu primer producto para que aparezca en tu tienda.", '<a class="btn btn-ms-primary" href="vendedorProducto.html"><i class="bi bi-plus-lg"></i>Nuevo producto</a>');
    lista.querySelectorAll("[data-eliminar]").forEach(b => b.addEventListener("click", async () => {
        if (!confirm(`¿Eliminar "${b.dataset.nombre}"? Si ya tiene pedidos, solo se ocultará del catálogo.`)) return;
        avisarResultado(await api("apiVendedor.php?accion=eliminarProducto", { idProducto: Number(b.dataset.eliminar) }));
        cargarProductos();
    }));
}

async function cargarVentas() {
    const selector = document.getElementById("filtroVentas");
    if (!selector.dataset.listo) {
        selector.dataset.listo = "1";
        selector.addEventListener("change", cargarVentas);
    }
    const resultado = await api("apiVendedor.php?accion=ventas");
    if (!resultado.ok) return avisar(resultado.message, "error");
    const filtro = selector.value;
    const ventas = resultado.data.filter(v => !filtro || (filtro === "abiertas" ? v.puedeCancelar : v.Estado === filtro));
    const lista = document.getElementById("listaVentas");
    lista.innerHTML = ventas.length ? `<div class="pn-lista">${ventas.map(v => `
        <article class="ms-card pn-item">
            <div class="pn-item-cab">
                <div><span class="quien">Pedido #${v.Id_Factura || v.Id_Venta} · ${escaparHtml(v.Nombre + " " + v.Apellido)}</span>
                    <span class="meta d-block">${fecha(v.Fecha, true)} · ${escaparHtml(v.Metodo_Pago || "")} · ${TEXTO_ENTREGA[v.Tipo_Entrega] || "—"}</span></div>
                <div class="badges">${insigniaEstado(v.Estado)}<span class="badge"><i class="bi bi-truck"></i>${escaparHtml(v.Estado_Envio)}</span><span class="badge">${pesos(v.Total)}</span></div>
            </div>
            <ul class="pn-filas">${v.productos.map(p => `<li><span>${p.Cantidad} × ${escaparHtml(p.Nombre_Producto)}</span>
                <span class="sec">${[p.Talla_Seleccionada, p.Color_Seleccionado].filter(Boolean).map(escaparHtml).join(" · ")}</span></li>`).join("")}</ul>
            <p class="meta">${v.Direccion_Entrega ? `<i class="bi bi-geo-alt"></i> ${escaparHtml(v.Direccion_Entrega)} · ` : ""}${v.Nombre_Destinatario
                ? `Recibe: ${escaparHtml(v.Nombre_Destinatario)} · ${escaparHtml(v.Telefono_Contacto || "")}` : `Tel. del cliente: ${escaparHtml(v.Telefono || "—")}`}${Number(v.Descuento) > 0 ? ` · Cupón ${escaparHtml(v.Codigo_Cupon || "")}: -${pesos(v.Descuento)}` : ""}</p>
            <div class="acciones">
                ${v.siguientes.length ? `<form class="pn-seguimiento" data-venta="${v.Id_Venta}"><label class="visually-hidden" for="estado${v.Id_Venta}">Nueva etapa</label>
                    <select class="form-select form-select-sm" id="estado${v.Id_Venta}" name="estado">${v.siguientes.map(s => `<option>${escaparHtml(s)}</option>`).join("")}</select>
                    <button class="btn btn-sm btn-ms-primary" type="submit">Actualizar</button></form>` : ""}
                ${v.puedeCancelar ? `<button class="btn btn-sm btn-outline-danger" data-cancelar="${v.Id_Venta}">Cancelar venta</button>` : ""}
                ${v.Comprobante_QR ? `<a class="btn btn-sm btn-soft" href="${rutaImagen(v.Comprobante_QR)}" target="_blank" rel="noopener"><i class="bi bi-receipt"></i>Comprobante</a>` : ""}
                <a class="btn btn-sm btn-soft" href="chat.html?con=${v.Id_Usuario}"><i class="bi bi-chat-dots"></i>Escribir al cliente</a>
            </div>
        </article>`).join("")}</div>` : vacio("bi-receipt", "No hay ventas con ese filtro", "Cuando un cliente te compre, el pedido aparecerá aquí.");

    lista.querySelectorAll("[data-venta]").forEach(f => f.addEventListener("submit", async e => {
        e.preventDefault();
        f.querySelector("button").disabled = true;
        avisarResultado(await api("apiVendedor.php?accion=estadoEnvio", { idVenta: Number(f.dataset.venta), estado: f.estado.value }));
        cargarVentas();
    }));
    lista.querySelectorAll("[data-cancelar]").forEach(b => b.addEventListener("click", async () => {
        const motivo = prompt("¿Por qué cancelas esta venta? (el cliente verá el motivo)");
        if (motivo === null) return;
        avisarResultado(await api("apiVendedor.php?accion=cancelarVenta", { idVenta: Number(b.dataset.cancelar), motivo }));
        cargarVentas();
    }));
}

async function cargarAvisos() {
    const formulario = document.getElementById("formAviso");
    if (!formulario.dataset.listo) {
        formulario.dataset.listo = "1";
        const alternar = () => {
            const imagen = formulario.tipo.value === "Imagen";
            document.getElementById("grupoTexto").hidden = imagen;
            document.getElementById("grupoImagen").hidden = !imagen;
        };
        formulario.addEventListener("change", alternar);
        alternar();
        formulario.addEventListener("submit", async e => {
            e.preventDefault();
            const resultado = await api("apiVendedor.php?accion=crearAviso", new FormData(formulario));
            mostrarMensaje(document.getElementById("mensajeAviso"), resultado.message, resultado.ok ? "" : "error");
            if (resultado.ok) { formulario.reset(); alternar(); cargarAvisos(); }
        });
    }
    const resultado = await api("apiVendedor.php?accion=avisos");
    if (!resultado.ok) return;
    const lista = document.getElementById("listaAvisos");
    lista.innerHTML = resultado.data.length ? `<div class="pn-avisos">${resultado.data.map(a => `
        <article class="ms-card pn-aviso">
            ${a.Tipo === "Imagen" ? `<img class="pn-aviso-img" src="${rutaImagen(a.Contenido)}" alt="Aviso" loading="lazy">` : `<p class="pn-aviso-texto">${escaparHtml(a.Contenido)}</p>`}
            <div class="pn-aviso-pie"><span class="meta">${fecha(a.Fecha_Publicacion, true)}</span>
                <button class="btn btn-sm btn-outline-danger btn-icono" data-eliminar="${a.Id_Aviso}" aria-label="Eliminar aviso"><i class="bi bi-trash3"></i></button></div>
        </article>`).join("")}</div>` : vacio("bi-megaphone", "No has publicado avisos", "Los avisos aparecen arriba del catálogo de tu tienda.");
    lista.querySelectorAll("[data-eliminar]").forEach(b => b.addEventListener("click", async () => {
        avisarResultado(await api("apiVendedor.php?accion=eliminarAviso", { idAviso: Number(b.dataset.eliminar) }));
        cargarAvisos();
    }));
}

async function cargarPqrsVendedor() {
    const resultado = await api("apiVendedor.php?accion=pqrs");
    if (!resultado.ok) return;
    const lista = document.getElementById("listaPqrs");
    lista.innerHTML = resultado.data.length ? `<div class="pn-lista">${resultado.data.map(q => `
        <article class="ms-card pn-item">
            <div class="pn-item-cab"><span class="quien">${escaparHtml(q.Nombre + " " + q.Apellido)}</span>
                <div class="badges"><span class="badge">${escaparHtml(q.Tipo)}</span>${insigniaEstado(q.Estado)}</div></div>
            <p>${escaparHtml(q.Descripcion)}</p>
            <span class="meta">${fecha(q.Fecha, true)}</span>
            ${q.Respuesta ? `<div class="pn-respuesta"><b>Tu respuesta</b>${escaparHtml(q.Respuesta)}</div>`
            : `<form data-pqrs="${q.Id_PQRS}" class="d-grid gap-2"><label class="visually-hidden" for="respuesta${q.Id_PQRS}">Respuesta</label>
                <textarea class="form-control" id="respuesta${q.Id_PQRS}" name="respuesta" rows="2" maxlength="1000" required placeholder="Escribe tu respuesta al cliente"></textarea>
                <div class="pn-acciones"><button class="btn btn-ms-primary btn-sm" type="submit">Responder</button></div></form>`}
        </article>`).join("")}</div>` : vacio("bi-chat-square-text", "Tu tienda no tiene PQRS", "Aquí verás las peticiones, quejas, reclamos y sugerencias de tus clientes.");
    lista.querySelectorAll("[data-pqrs]").forEach(f => f.addEventListener("submit", async e => {
        e.preventDefault();
        avisarResultado(await api("apiVendedor.php?accion=responderPqrs", { idPqrs: Number(f.dataset.pqrs), respuesta: f.respuesta.value }));
        cargarPqrsVendedor();
    }));
}

async function cargarCalificaciones() {
    const resultado = await api("apiVendedor.php?accion=calificaciones");
    if (!resultado.ok) return;
    const lista = resultado.data;
    const promedio = lista.length ? lista.reduce((s, c) => s + Number(c.Puntuacion), 0) / lista.length : 0;
    document.getElementById("promedio").innerHTML = lista.length
        ? `<span class="nota">${promedio.toFixed(1)}<small> / 5</small></span><div>${estrellas(promedio)}<p class="text-muted mb-0">${lista.length} ${lista.length === 1 ? "calificación" : "calificaciones"}</p></div>`
        : `<p class="pn-vacio-texto">Tu tienda aún no tiene calificaciones.</p>`;
    document.getElementById("listaCalificaciones").innerHTML = lista.length ? `<div class="pn-lista">${lista.map(c => `
        <article class="ms-card pn-item"><div class="pn-item-cab"><span class="quien">${escaparHtml(c.Nombre)}</span>${estrellas(c.Puntuacion)}</div>
            ${c.Comentario ? `<p>${escaparHtml(c.Comentario)}</p>` : ""}<span class="meta">${fecha(c.Fecha)}</span></article>`).join("")}</div>` : "";
}

async function cargarMembresia() {
    const resultado = await api("apiVendedor.php?accion=membresias");
    if (!resultado.ok) return;
    const boton = document.getElementById("activarGratis");
    boton.hidden = resultado.data.length > 0;
    document.getElementById("listaMembresias").innerHTML = resultado.data.length ? `<div class="ms-card pn-tabla"><table class="table pn-apilable">
        <thead><tr><th>Inicio</th><th>Fin</th><th>Estado</th><th class="num">Valor</th></tr></thead>
        <tbody>${resultado.data.map(m => `<tr><td class="principal">${fecha(m.Fecha_Inicio_Membresia)}</td><td data-label="Fin">${fecha(m.Fecha_Fin_Membresia)}</td>
            <td data-label="Estado">${insigniaEstado(new Date(m.Fecha_Fin_Membresia.replace(" ", "T")) > new Date() ? "Activa" : "Vencido")}</td>
            <td class="num" data-label="Valor">${Number(m.Valor_Pagado) ? pesos(m.Valor_Pagado) : "Gratis"}</td></tr>`).join("")}</tbody></table></div>`
        : vacio("bi-award", "Todavía no has activado tu membresía", "El primer mes es gratis. El pago de la membresía todavía no está habilitado.");
    if (!boton.dataset.listo) {
        boton.dataset.listo = "1";
        boton.addEventListener("click", async () => {
            avisarResultado(await api("apiVendedor.php?accion=activarMembresia", {}));
            cargarMembresia();
        });
    }
}