/* Chat: sin ?con= muestra la lista de conversaciones (Chat/Index); con ?con=ID, la conversación (Chat/Conversacion).
   En vez de SignalR, la conversación abierta pregunta cada 4 segundos si hay mensajes nuevos. */
let idOtro = 0;
let ultimoId = 0;

document.addEventListener("DOMContentLoaded", async () => {
    if (!await protegerPagina()) return;
    idOtro = Number(parametro("con")) || 0;
    if (idOtro) abrirConversacion();
    else cargarContactos();
});

function inicial(nombre) {
    return escaparHtml(String(nombre || "?").trim().charAt(0).toUpperCase());
}

async function cargarContactos() {
    document.getElementById("vistaLista").hidden = false;
    const resultado = await api("apiChat.php?accion=contactos");
    if (!resultado.ok) return avisar(resultado.message, "error");
    const { contactos, usuarios } = resultado.data;

    if (usuarios.length) {
        const nuevo = document.getElementById("nuevoChat");
        nuevo.hidden = false;
        nuevo.querySelector("select").innerHTML = `<option value="">Elige a quién escribir...</option>` +
            usuarios.map(u => `<option value="${u.Id_Usuario}">${escaparHtml(u.Nombre + " " + u.Apellido)} (${escaparHtml(u.Rol)})</option>`).join("");
        nuevo.querySelector("form").addEventListener("submit", e => {
            e.preventDefault();
            const id = e.target.querySelector("select").value;
            if (id) location.href = "chat.html?con=" + id;
        });
    }

    document.getElementById("listaContactos").innerHTML = contactos.length ? `<ul class="ms-conv">${contactos.map(c => {
        const nombre = c.Tienda || `${c.Nombre} ${c.Apellido}`;
        return `<li${Number(c.SinLeer) > 0 ? ' class="nuevo"' : ""}><a href="chat.html?con=${c.Otro}">
            ${c.Foto_Perfil ? `<img class="ms-persona" src="${rutaImagen(c.Foto_Perfil)}" alt="">` : `<span class="ms-persona" aria-hidden="true">${inicial(nombre)}</span>`}
            <span class="overflow-hidden"><span class="quien">${escaparHtml(nombre)}</span><span class="ultimo">${escaparHtml(c.Ultimo || "")}</span></span>
            <span class="lado"><span>${fecha(c.Fecha)}</span>${Number(c.SinLeer) > 0 ? `<span class="ms-contador">${c.SinLeer}</span>` : ""}</span>
        </a></li>`;
    }).join("")}</ul>` : vacio("bi-chat-dots", "Aún no tienes conversaciones", "Escríbele a una tienda desde su página o desde un producto.", '<a class="btn btn-ms-primary" href="categorias.html">Ver tiendas</a>');
}

function burbuja(m) {
    const mia = m.origen === sesionActual.id;
    const cupon = m.cupon ? `<div class="ms-cupon-tarjeta"><span class="rotulo d-block">Cupón</span><span class="ms-cupon-codigo d-block">${escaparHtml(m.cupon.codigo)}</span>
        <span class="vigencia d-block">${escaparHtml(m.cupon.descripcion)} · hasta el ${escaparHtml(m.cupon.vigencia)}</span></div>` : "";
    return `<div class="ms-burbuja-fila ${mia ? "mia" : "ajena"}"><div class="ms-burbuja">${cupon}<p class="ms-burbuja-texto">${escaparHtml(m.texto)}</p>
        <span class="ms-burbuja-hora">${m.fecha} ${m.hora}</span></div></div>`;
}

async function abrirConversacion() {
    const resultado = await api("apiChat.php?accion=conversacion&con=" + idOtro);
    if (!resultado.ok) {
        document.getElementById("vistaLista").hidden = false;
        document.getElementById("listaContactos").innerHTML = vacio("bi-chat-dots", escaparHtml(resultado.message), "", '<a class="btn btn-ms-primary" href="chat.html">Ver mis conversaciones</a>');
        return;
    }
    const { otro, mensajes, puedeEscribir, misCupones } = resultado.data;
    document.getElementById("vistaConversacion").hidden = false;
    const nombre = otro.Tienda || `${otro.Nombre} ${otro.Apellido}`;
    document.getElementById("personaOtro").outerHTML = otro.Foto_Perfil
        ? `<img class="ms-persona chica" id="personaOtro" src="${rutaImagen(otro.Foto_Perfil)}" alt="">`
        : `<span class="ms-persona chica" id="personaOtro" aria-hidden="true">${inicial(nombre)}</span>`;
    document.getElementById("nombreOtro").textContent = nombre;
    document.getElementById("rolOtro").textContent = otro.Tienda ? `${otro.Nombre} ${otro.Apellido} · ${otro.Rol}` : otro.Rol;
    document.getElementById("formMensaje").hidden = !puedeEscribir;

    const lista = document.getElementById("mensajes");
    lista.innerHTML = mensajes.length ? mensajes.map(burbuja).join("") : `<p class="ms-chat-vacio">Escribe el primer mensaje.</p>`;
    bajar();
    ultimoId = mensajes.length ? mensajes[mensajes.length - 1].id : 0;

    // Un vendedor, al hablar con un cliente, puede mandarle uno de sus cupones vigentes.
    if (misCupones.length) {
        const zona = document.getElementById("zonaCupon");
        zona.hidden = false;
        zona.querySelector("select").innerHTML = `<option value="">Elige un cupón...</option>` + misCupones.map(c =>
            `<option value="${c.Id_cupones}">${escaparHtml(c.Codigo)} (${c.Tipo_Descuento === "Porcentaje" ? Number(c.Valor) + "%" : pesos(c.Valor)})</option>`).join("");
        zona.addEventListener("submit", async e => {
            e.preventDefault();
            const select = zona.querySelector("select");
            if (!select.value) return;
            avisarResultado(await api("apiVendedor.php?accion=enviarCupon", { idCliente: idOtro, idCupon: Number(select.value) }));
            select.value = "";
            buscarNuevos();
        });
    }

    document.getElementById("formMensaje").addEventListener("submit", enviarMensaje);
    document.getElementById("formReporte").addEventListener("submit", reportar);
    setInterval(buscarNuevos, 4000);
    refrescarContadores();
}

function bajar() {
    const caja = document.getElementById("cajaMensajes");
    caja.scrollTop = caja.scrollHeight;
}

async function buscarNuevos() {
    if (document.hidden) return;
    const resultado = await api(`apiChat.php?accion=nuevos&con=${idOtro}&desde=${ultimoId}`);
    if (!resultado.ok || !resultado.data.length) return;
    const lista = document.getElementById("mensajes");
    if (!ultimoId) lista.innerHTML = "";
    lista.insertAdjacentHTML("beforeend", resultado.data.map(burbuja).join(""));
    ultimoId = resultado.data[resultado.data.length - 1].id;
    bajar();
}

async function enviarMensaje(e) {
    e.preventDefault();
    const formulario = e.target;
    const texto = formulario.mensaje.value.trim();
    if (!texto) return;
    const boton = formulario.querySelector("button[type=submit]");
    boton.disabled = true;
    const resultado = await api("apiChat.php?accion=enviar", { idOtro, mensaje: texto });
    boton.disabled = false;
    const aviso = document.getElementById("avisoChat");
    aviso.hidden = resultado.ok;
    if (resultado.ok) {
        formulario.reset();
        buscarNuevos();
    } else {
        aviso.innerHTML = `<span>${escaparHtml(resultado.message)}</span>`;
    }
    formulario.mensaje.focus();
}

async function reportar(e) {
    e.preventDefault();
    const formulario = e.target;
    const resultado = await api("apiChat.php?accion=reportar", { idOtro, motivo: formulario.motivo.value });
    mostrarMensaje(document.getElementById("mensajeReporte"), resultado.message, resultado.ok ? "" : "error");
    if (resultado.ok) {
        formulario.reset();
        setTimeout(() => bootstrap.Modal.getInstance(document.getElementById("modalReporte"))?.hide(), 1200);
    }
}
