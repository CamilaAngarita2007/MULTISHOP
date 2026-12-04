const TIPOS_PQRS = { Peticion: "Petición", Queja: "Queja", Reclamo: "Reclamo", Sugerencia: "Sugerencia" };
const ICONOS_PQRS = { Peticion: "bi-question-circle", Queja: "bi-emoji-frown", Reclamo: "bi-exclamation-triangle", Sugerencia: "bi-lightbulb" };
const formulario = document.getElementById("formPqrs");

document.addEventListener("DOMContentLoaded", async () => {
    if (!await protegerPagina("Cliente")) return;
    cargarPqrs(true);
});

async function cargarPqrs(primeraVez) {
    const resultado = await api("apiCliente.php?accion=pqrs");
    if (!resultado.ok) return avisar(resultado.message, "error");
    const { pqrs, tiendas } = resultado.data;
    if (primeraVez) {
        formulario.idTienda.innerHTML = `<option value="">MultiShop (la plataforma)</option>` +
            tiendas.map(t => `<option value="${t.Id_Tienda}">${escaparHtml(t.Nombre_Tienda)}</option>`).join("");
        if (parametro("tienda")) formulario.idTienda.value = parametro("tienda");
    }
    document.getElementById("listaPqrs").innerHTML = pqrs.length ? `<ul class="ms-lista">${pqrs.map(q => `
        <li class="ms-card ms-pqrs">
            <div class="ms-pqrs-cab"><span class="badge"><i class="bi ${ICONOS_PQRS[q.Tipo] || "bi-chat"}"></i>${TIPOS_PQRS[q.Tipo] || escaparHtml(q.Tipo)}</span>
                <span class="badge"><i class="bi bi-shop"></i>${escaparHtml(q.Nombre_Tienda || "MultiShop")}</span>${insigniaEstado(q.Estado)}</div>
            <p class="texto">${escaparHtml(q.Descripcion)}</p>
            <div class="meta"><span><i class="bi bi-calendar3"></i>${fecha(q.Fecha, true)}</span></div>
            ${q.Respuesta ? `<div class="ms-respuesta"><i class="bi bi-reply" aria-hidden="true"></i><p><b>Respuesta</b>${escaparHtml(q.Respuesta)}</p></div>` : ""}
        </li>`).join("")}</ul>` : vacio("bi-chat-square-text", "No has enviado ninguna PQRS", "Si tienes una petición, queja, reclamo o sugerencia, escríbela en el formulario.");
}

formulario.addEventListener("submit", async e => {
    e.preventDefault();
    const boton = formulario.querySelector("button[type=submit]");
    boton.disabled = true;
    const resultado = await api("apiCliente.php?accion=crearPqrs", Object.fromEntries(new FormData(formulario).entries()));
    boton.disabled = false;
    mostrarMensaje(document.getElementById("mensajePqrs"), resultado.message, resultado.ok ? "" : "error");
    if (resultado.ok) {
        formulario.descripcion.value = "";
        cargarPqrs(false);
    }
});