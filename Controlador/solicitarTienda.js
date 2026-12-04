const formulario = document.getElementById("formSolicitud");

document.addEventListener("DOMContentLoaded", async () => {
    const sesion = await protegerPagina();
    if (!sesion) return;
    if (sesion.rol !== "Cliente") {
        document.getElementById("cajaSolicitud").innerHTML = vacio("bi-shop", sesion.rol === "Vendedor" ? "Ya tienes una tienda en MultiShop" : "Las solicitudes de tienda las hacen los clientes", "",
            sesion.rol === "Vendedor" ? '<a class="btn btn-ms-primary" href="vendedor.html">Ir a mi tienda</a>' : "");
        return;
    }
    const [categorias, estado] = await Promise.all([api("apiCuenta.php?accion=categorias"), api("apiCuenta.php?accion=estadoSolicitud")]);
    formulario.idCategoria.innerHTML = `<option value="" selected disabled>Seleccionar...</option>` +
        (categorias.data || []).map(c => `<option value="${c.Id_Categoria}">${escaparHtml(c.Nombre_Categoria)}</option>`).join("");
    if (estado.ok && estado.data.pendiente) mostrarPendiente();
});

function mostrarPendiente() {
    document.getElementById("cajaSolicitud").innerHTML = `<div class="ms-card ms-pendiente text-center">
        <span class="ms-auth-icono mx-auto"><i class="bi bi-hourglass-split"></i></span>
        <h1 class="h3">Tu solicitud está en revisión</h1>
        <p class="text-muted mb-4">Un administrador la revisará pronto. Te avisaremos en tu bandeja de mensajes.</p>
        <a class="btn btn-outline-ms" href="Inicio.html">Volver al inicio</a></div>`;
}

formulario.addEventListener("submit", async function (event) {
    event.preventDefault();
    const boton = formulario.querySelector("button[type='submit']");
    const mensaje = document.getElementById("mensajeSolicitud");
    boton.disabled = true;
    mostrarMensaje(mensaje, "Enviando tu solicitud...");
    const resultado = await api("apiCuenta.php?accion=solicitarTienda", new FormData(formulario));
    boton.disabled = false;
    mostrarMensaje(mensaje, resultado.message, resultado.ok ? "" : "error");
    if (resultado.ok) {
        avisar(resultado.message);
        mostrarPendiente();
    }
});
