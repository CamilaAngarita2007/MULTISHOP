/* Panel del administrador. Cada vista llama a su función según data-pagina del <body>. */
const PAGINAS_ADMIN = {
    resumen: cargarResumenAdmin,
    peticiones: cargarPeticiones,
    usuarios: cargarUsuarios,
    usuario: cargarUsuario,
    tiendas: cargarTiendasAdmin,
    tienda: cargarTiendaAdmin,
    pqrs: cargarPqrsAdmin,
    logs: cargarLogs
};
const NOMBRES_DOCUMENTO = {
    CertificadoMatriculaMercantil: "Certificado de matrícula mercantil", CertificadoEstablecimiento: "Certificado de establecimiento", NIT: "NIT",
    ResolucionAutorizacionFacturacion: "Resolución de facturación", RIT: "RIT", UsoDelSuelo: "Uso del suelo"
};

document.addEventListener("DOMContentLoaded", async () => {
    const pagina = document.body.dataset.pagina;
    const activa = { usuario: "adminUsuarios.html", tienda: "adminTiendas.html" }[pagina];
    if (!await iniciarPanel("admin", activa)) return;
    PAGINAS_ADMIN[pagina]?.();
});

function documentos(docs) {
    const claves = Object.keys(docs || {});
    return claves.length ? `<details class="pn-docs"><summary>Ver documentos (${claves.length})</summary><ul>${claves.map(k =>
        `<li><a href="${rutaImagen(docs[k])}" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> ${NOMBRES_DOCUMENTO[k] || escaparHtml(k)}</a></li>`).join("")}</ul></details>`
        : `<span class="meta">Sin documentos adjuntos</span>`;
}

async function accion(ruta, datos, recargar) {
    avisarResultado(await api("apiAdmin.php?accion=" + ruta, datos));
    recargar();
}

async function cargarResumenAdmin() {
    const r = await api("apiAdmin.php?accion=resumen");
    if (!r.ok) return;
    const d = r.data;
    document.getElementById("cifras").innerHTML = [
        [d.usuarios, "Usuarios", "adminUsuarios.html"], [d.tiendas, "Tiendas", "adminTiendas.html"],
        [d.peticionesPendientes, "Peticiones pendientes", "adminPeticiones.html"], [d.pqrsPendientes, "PQRS pendientes", "adminPqrs.html"],
        [pesos(d.ventas), "Ventas finalizadas", "adminTiendas.html"]
    ].map(([v, e, l]) => `<a class="ms-card ms-stat" href="${l}"><span class="valor">${v}</span><span class="etiqueta">${e}</span></a>`).join("");
}

async function cargarPeticiones() {
    const r = await api("apiAdmin.php?accion=peticiones");
    if (!r.ok) return;
    const lista = document.getElementById("lista");
    lista.innerHTML = r.data.length ? `<div class="pn-lista">${r.data.map(p => `
        <article class="ms-card pn-item">
            <div class="pn-item-cab"><span class="quien">${escaparHtml(p.Nombre_Tienda_Solicitada)}</span>
                <div class="badges"><span class="badge"><i class="bi ${iconoCategoria(p.Nombre_Categoria)}"></i>${escaparHtml(p.Nombre_Categoria)}</span>${insigniaEstado(p.Estado)}</div></div>
            <p>Solicitante: <a href="adminUsuario.html?id=${p.Id_Usuario}">${escaparHtml(p.Nombre + " " + p.Apellido)}</a> · ${escaparHtml(p.Correo)}</p>
            <span class="meta">${fecha(p.Fecha, true)}</span>
            ${documentos(p.documentos)}
            ${p.Estado === "Pendiente" ? `<div class="pn-acciones"><button class="btn btn-sm btn-outline-danger" data-rechazar="${p.Id_Peticion}">Rechazar</button>
                <button class="btn btn-sm btn-ms-primary" data-aprobar="${p.Id_Peticion}"><i class="bi bi-check2"></i>Aprobar y crear tienda</button></div>` : ""}
        </article>`).join("")}</div>` : vacio("bi-inbox", "No hay peticiones de tienda", "Cuando un cliente solicite abrir su tienda, aparecerá aquí.");
    lista.querySelectorAll("[data-aprobar]").forEach(b => b.addEventListener("click", () => accion("aprobarPeticion", { idPeticion: Number(b.dataset.aprobar) }, cargarPeticiones)));
    lista.querySelectorAll("[data-rechazar]").forEach(b => b.addEventListener("click", () => {
        if (confirm("¿Rechazar esta solicitud?")) accion("rechazarPeticion", { idPeticion: Number(b.dataset.rechazar) }, cargarPeticiones);
    }));
}

async function cargarUsuarios() {
    const r = await api("apiAdmin.php?accion=usuarios");
    if (!r.ok) return;
    const filtro = document.getElementById("filtroUsuarios");
    const pintar = () => {
        const texto = filtro.value.trim().toLowerCase();
        const lista = r.data.filter(u => !texto || `${u.Nombre} ${u.Apellido} ${u.Correo} ${u.Rol}`.toLowerCase().includes(texto));
        document.getElementById("lista").innerHTML = lista.length ? `<div class="ms-card pn-tabla"><table class="table pn-apilable">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th><th class="num">Infracciones</th><th></th></tr></thead>
            <tbody>${lista.map(u => `<tr><td class="principal">${escaparHtml(u.Nombre + " " + u.Apellido)}</td><td data-label="Correo">${escaparHtml(u.Correo)}</td>
                <td data-label="Rol">${escaparHtml(u.Rol)}</td><td data-label="Estado">${insigniaEstado(u.Estado_Cuenta)}</td><td class="num" data-label="Infracciones">${u.Contador_Infracciones}</td>
                <td class="sin-etiqueta"><div class="acciones"><a class="btn btn-sm btn-outline-ms" href="adminUsuario.html?id=${u.Id_Usuario}">Ver</a></div></td></tr>`).join("")}</tbody></table></div>`
            : vacio("bi-people", "Ningún usuario coincide", "Prueba con otro nombre, correo o rol.");
    };
    filtro.addEventListener("input", pintar);
    pintar();
}

async function cargarUsuario() {
    const id = Number(parametro("id"));
    const r = await api("apiAdmin.php?accion=usuario&id=" + id);
    if (!r.ok) { document.getElementById("detalle").innerHTML = vacio("bi-person-x", escaparHtml(r.message)); return; }
    const u = r.data;
    const bloqueado = u.Estado_Cuenta === "Bloqueado";
    document.getElementById("detalle").innerHTML = `
        <div class="ms-page-head"><div class="pn-tienda-cab"><img src="${rutaImagen(u.Foto_Perfil)}" alt="">
            <div><h1>${escaparHtml(u.Nombre + " " + u.Apellido)}</h1><p>${escaparHtml(u.Rol)} · ${insigniaEstado(u.Estado_Cuenta)}</p></div></div>
            <div class="acciones"><a class="btn btn-outline-secondary" href="adminUsuarios.html"><i class="bi bi-arrow-left"></i>Usuarios</a>
                ${u.esYo ? "" : `<a class="btn btn-soft" href="chat.html?con=${u.Id_Usuario}"><i class="bi bi-chat-dots"></i>Escribirle</a>`}</div></div>
        ${bloqueado ? `<div class="alert alert-danger"><span>Bloqueado${u.Fecha_Bloqueo_Fin ? " hasta el " + fecha(u.Fecha_Bloqueo_Fin) : ""}. ${escaparHtml(u.Motivo_Bloqueo || "")}</span></div>` : ""}
        <div class="ms-card pn-panel"><div class="pn-panel-cab"><h2>Datos</h2></div><div class="pn-panel-cuerpo"><dl class="pn-datos">
            <div><dt>Correo</dt><dd>${escaparHtml(u.Correo)}</dd></div><div><dt>Teléfono</dt><dd>${escaparHtml(u.Telefono || "—")}</dd></div>
            <div><dt>Dirección</dt><dd>${escaparHtml(u.Direccion_Envio || "—")}</dd></div><div><dt>Registro</dt><dd>${fecha(u.Fecha_Registro)}</dd></div>
            <div><dt>Último ingreso</dt><dd>${u.Ultimo_Login ? fecha(u.Ultimo_Login, true) : "—"}</dd></div><div><dt>Infracciones</dt><dd>${u.Contador_Infracciones}</dd></div>
            ${u.tienda ? `<div><dt>Tienda</dt><dd><a href="adminTienda.html?id=${u.tienda.Id_Tienda}">${escaparHtml(u.tienda.Nombre_Tienda)}</a> ${insigniaEstado(u.tienda.Estado)}</dd></div>` : ""}
        </dl></div></div>
        ${u.esYo ? "" : `<div class="ms-card pn-panel mt-4"><div class="pn-panel-cab"><h2>Acciones</h2></div><div class="pn-panel-cuerpo d-grid gap-3">
            <div class="d-flex flex-wrap gap-2">
                ${bloqueado ? `<button class="btn btn-ms-primary" id="desbloquear"><i class="bi bi-unlock"></i>Desbloquear</button>` : ""}
                ${u.Rol === "Admin" ? `<button class="btn btn-outline-secondary" id="quitarAdmin">Quitar rol de administrador</button>` : `<button class="btn btn-outline-secondary" id="promoverAdmin"><i class="bi bi-shield-check"></i>Hacer administrador</button>`}
            </div>
            ${!bloqueado && u.Rol !== "Admin" ? `<form id="formBloqueo" class="pn-campos">
                <div><label class="form-label" for="dias">Días de bloqueo</label><input type="number" id="dias" name="dias" class="form-control" min="1" max="3650" value="90"></div>
                <div><label class="form-label" for="razon">Motivo</label><input id="razon" name="razon" class="form-control" maxlength="500" required></div>
                <div class="ancho pn-acciones"><button class="btn btn-danger" type="submit"><i class="bi bi-lock"></i>Bloquear cuenta</button></div></form>` : ""}
        </div></div>`}
        <section class="pn-seccion"><h2 class="pn-subtitulo">PQRS del usuario</h2>${u.pqrs.length ? `<div class="pn-lista">${u.pqrs.map(q => `<article class="ms-card pn-item">
            <div class="pn-item-cab"><span class="quien">${escaparHtml(q.Tipo)} · ${escaparHtml(q.Nombre_Tienda || "MultiShop")}</span>${insigniaEstado(q.Estado)}</div>
            <p>${escaparHtml(q.Descripcion)}</p><span class="meta">${fecha(q.Fecha, true)}</span></article>`).join("")}</div>` : `<p class="pn-vacio-texto">Sin PQRS.</p>`}</section>`;
    const recargar = () => cargarUsuario();
    document.getElementById("desbloquear")?.addEventListener("click", () => accion("desbloquearUsuario", { idUsuario: id }, recargar));
    document.getElementById("promoverAdmin")?.addEventListener("click", () => { if (confirm("¿Dar rol de administrador a este usuario?")) accion("promoverAdmin", { idUsuario: id }, recargar); });
    document.getElementById("quitarAdmin")?.addEventListener("click", () => accion("quitarAdmin", { idUsuario: id }, recargar));
    document.getElementById("formBloqueo")?.addEventListener("submit", e => {
        e.preventDefault();
        accion("bloquearUsuario", { idUsuario: id, dias: Number(e.target.dias.value), razon: e.target.razon.value }, recargar);
    });
}

async function cargarTiendasAdmin() {
    const r = await api("apiAdmin.php?accion=tiendas");
    if (!r.ok) return;
    document.getElementById("lista").innerHTML = `<div class="ms-card pn-tabla"><table class="table pn-apilable">
        <thead><tr><th>Tienda</th><th>Categoría</th><th>Vendedor</th><th class="num">Productos</th><th>Estado</th><th></th></tr></thead>
        <tbody>${r.data.map(t => `<tr><td class="principal"><div class="pn-celda-prod"><img class="pn-thumb rounded-circle" src="${rutaImagen(t.Logo)}" alt=""><span>${escaparHtml(t.Nombre_Tienda)}</span></div></td>
            <td data-label="Categoría">${escaparHtml(t.Nombre_Categoria)}</td><td data-label="Vendedor">${escaparHtml(t.Nombre + " " + t.Apellido)}</td><td class="num" data-label="Productos">${t.Productos}</td>
            <td data-label="Estado">${insigniaEstado(t.Estado)}</td><td class="sin-etiqueta"><div class="acciones"><a class="btn btn-sm btn-outline-ms" href="adminTienda.html?id=${t.Id_Tienda}">Ver</a></div></td></tr>`).join("")}</tbody></table></div>`;
}

async function cargarTiendaAdmin() {
    const id = Number(parametro("id"));
    const r = await api("apiAdmin.php?accion=tienda&id=" + id);
    if (!r.ok) { document.getElementById("detalle").innerHTML = vacio("bi-shop", escaparHtml(r.message)); return; }
    const t = r.data;
    document.getElementById("detalle").innerHTML = `
        <div class="ms-page-head"><div class="pn-tienda-cab"><img src="${rutaImagen(t.Logo)}" alt="">
            <div><h1>${escaparHtml(t.Nombre_Tienda)}</h1><p>${escaparHtml(t.Nombre_Categoria)} · ${insigniaEstado(t.Estado)}</p></div></div>
            <div class="acciones"><a class="btn btn-outline-secondary" href="adminTiendas.html"><i class="bi bi-arrow-left"></i>Tiendas</a>
                <a class="btn btn-soft" href="tienda.html?id=${t.Id_Tienda}"><i class="bi bi-eye"></i>Ver tienda</a>
                <button class="btn ${t.Estado === "Activa" ? "btn-danger" : "btn-ms-primary"}" id="alternar">${t.Estado === "Activa" ? '<i class="bi bi-lock"></i>Bloquear tienda' : '<i class="bi bi-unlock"></i>Reactivar tienda'}</button></div></div>
        <div class="ms-card pn-panel"><div class="pn-panel-cab"><h2>Datos</h2></div><div class="pn-panel-cuerpo"><dl class="pn-datos">
            <div><dt>Vendedor</dt><dd><a href="adminUsuario.html?id=${t.Id_Usuario}">${escaparHtml(t.Nombre + " " + t.Apellido)}</a></dd></div>
            <div><dt>Correo</dt><dd>${escaparHtml(t.Correo)}</dd></div><div><dt>Dirección</dt><dd>${escaparHtml(t.Direccion || "—")}</dd></div>
            <div><dt>Horario</dt><dd>${escaparHtml(t.Horario || "—")}</dd></div><div><dt>Métodos de pago</dt><dd>${escaparHtml(t.Metodos_Pago_Habilitados || "—")}</dd></div>
            <div><dt>Documentos</dt><dd>${documentos(t.documentos)}</dd></div>
        </dl></div></div>
        <section class="pn-seccion"><h2 class="pn-subtitulo">Productos (${t.productos.length})</h2>${t.productos.length ? `<div class="ms-card pn-tabla"><table class="table pn-apilable">
            <thead><tr><th>Producto</th><th class="num">Precio</th><th class="num">Stock</th><th>Estado</th></tr></thead>
            <tbody>${t.productos.map(p => `<tr><td class="principal"><div class="pn-celda-prod"><img class="pn-thumb" src="${rutaImagen(p.Imagen)}" alt=""><span>${escaparHtml(p.Nombre_Producto)}</span></div></td>
                <td class="num" data-label="Precio">${pesos(p.Precio)}</td><td class="num" data-label="Stock">${p.Stock}</td>
                <td data-label="Estado">${insigniaEstado(Number(p.Activo) ? "Activo" : "Inactivo")}</td></tr>`).join("")}</tbody></table></div>` : `<p class="pn-vacio-texto">Sin productos.</p>`}</section>
        <section class="pn-seccion"><h2 class="pn-subtitulo">PQRS de la tienda</h2>${t.pqrs.length ? `<div class="pn-lista">${t.pqrs.map(q => `<article class="ms-card pn-item">
            <div class="pn-item-cab"><span class="quien">${escaparHtml(q.Tipo)}</span>${insigniaEstado(q.Estado)}</div><p>${escaparHtml(q.Descripcion)}</p>
            ${q.Respuesta ? `<div class="pn-respuesta"><b>Respuesta</b>${escaparHtml(q.Respuesta)}</div>` : ""}<span class="meta">${fecha(q.Fecha, true)}</span></article>`).join("")}</div>`
            : `<p class="pn-vacio-texto">Sin PQRS.</p>`}</section>`;
    document.getElementById("alternar").addEventListener("click", () => {
        if (confirm(t.Estado === "Activa" ? "¿Bloquear esta tienda? Dejará de verse en el catálogo." : "¿Reactivar esta tienda?")) accion("alternarTienda", { idTienda: id }, cargarTiendaAdmin);
    });
}

async function cargarPqrsAdmin() {
    const r = await api("apiAdmin.php?accion=pqrs");
    if (!r.ok) return;
    const lista = document.getElementById("lista");
    lista.innerHTML = r.data.length ? `<div class="pn-lista">${r.data.map(q => `
        <article class="ms-card pn-item">
            <div class="pn-item-cab"><a class="quien" href="adminUsuario.html?id=${q.Id_Usuario}">${escaparHtml(q.Nombre + " " + q.Apellido)}</a>
                <div class="badges"><span class="badge">${escaparHtml(q.Tipo)}</span>${insigniaEstado(q.Estado)}</div></div>
            <p>${escaparHtml(q.Descripcion)}</p><span class="meta">${fecha(q.Fecha, true)}</span>
            ${q.Respuesta ? `<div class="pn-respuesta"><b>Respuesta</b>${escaparHtml(q.Respuesta)}</div>`
            : `<form data-pqrs="${q.Id_PQRS}" class="d-grid gap-2"><label class="visually-hidden" for="respuesta${q.Id_PQRS}">Respuesta</label>
                <textarea class="form-control" id="respuesta${q.Id_PQRS}" name="respuesta" rows="2" maxlength="1000" required placeholder="Escribe la respuesta"></textarea>
                <div class="pn-acciones"><button class="btn btn-ms-primary btn-sm" type="submit">Responder</button></div></form>`}
        </article>`).join("")}</div>` : vacio("bi-chat-square-text", "No hay PQRS de la plataforma", "Aquí llegan las PQRS dirigidas a MultiShop y los reportes de chat.");
    lista.querySelectorAll("[data-pqrs]").forEach(f => f.addEventListener("submit", e => {
        e.preventDefault();
        accion("responderPqrs", { idPqrs: Number(f.dataset.pqrs), respuesta: f.respuesta.value }, cargarPqrsAdmin);
    }));
}

async function cargarLogs() {
    const r = await api("apiAdmin.php?accion=logs");
    if (!r.ok) return;
    document.getElementById("lista").innerHTML = r.data.length ? `<div class="ms-card pn-tabla"><table class="table pn-apilable">
        <thead><tr><th>Fecha</th><th>Administrador</th><th>Acción</th><th>Detalle</th></tr></thead>
        <tbody>${r.data.map(l => `<tr><td class="principal">${fecha(l.Fecha, true)}</td><td data-label="Administrador">${escaparHtml(l.Nombre + " " + l.Apellido)}</td>
            <td data-label="Acción">${escaparHtml(l.Accion)}</td><td class="bloque" data-label="Detalle">${escaparHtml(l.Entidad_Afectada || "")}</td></tr>`).join("")}</tbody></table></div>`
        : vacio("bi-journal-text", "No hay acciones registradas");
}
