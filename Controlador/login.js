const formulario = document.getElementById("formLogin");

document.addEventListener("DOMContentLoaded", async () => {
    const sesion = await cargarSesion();
    if (sesion) location.href = destino(sesion.rol);
});

// Solo se vuelve a páginas propias (nada de direcciones externas).
function destino(rol) {
    const volver = parametro("volver");
    if (volver && /^[A-Za-z]+\.html(\?[\w=&%.-]*)?$/.test(volver)) return volver;
    return rol === "Vendedor" ? "vendedor.html" : rol === "Admin" ? "admin.html" : "Inicio.html";
}

formulario.addEventListener("submit", async function (event) {
    event.preventDefault();
    const boton = formulario.querySelector("button[type='submit']");
    const mensaje = document.getElementById("mensajeLogin");
    const datos = Object.fromEntries(new FormData(formulario).entries());
    boton.disabled = true;
    mostrarMensaje(mensaje, "Ingresando...");
    const resultado = await api("apiCuenta.php?accion=login", datos);
    boton.disabled = false;
    if (resultado.ok) {
        mostrarMensaje(mensaje, resultado.message);
        location.href = destino(resultado.data.rol);
    } else {
        mostrarMensaje(mensaje, resultado.message, "error");
    }
});
