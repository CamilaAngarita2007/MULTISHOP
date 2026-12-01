const formPerfil = document.getElementById("formPerfil");
const formContrasena = document.getElementById("formContrasena");

document.addEventListener("DOMContentLoaded", async () => {
    if (!await protegerPagina()) return;
    formPerfil.foto.addEventListener("change", () => {
        if (formPerfil.foto.files[0]) document.getElementById("fotoPerfil").src = URL.createObjectURL(formPerfil.foto.files[0]);
    });
    cargarPerfil();
});

async function cargarPerfil() {
    const resultado = await api("apiCuenta.php?accion=perfil");
    if (!resultado.ok) return avisar(resultado.message, "error");
    const u = resultado.data;
    formPerfil.nombre.value = u.Nombre;
    formPerfil.apellido.value = u.Apellido;
    formPerfil.telefono.value = u.Telefono || "";
    formPerfil.direccion.value = u.Direccion_Envio || "";
    document.getElementById("nombrePerfil").textContent = `${u.Nombre} ${u.Apellido}`;
    document.getElementById("correoPerfil").textContent = u.Correo;
    document.getElementById("rolPerfil").textContent = u.Rol;
    document.getElementById("desdePerfil").textContent = "Desde el " + fecha(u.Fecha_Registro);
    document.getElementById("fotoPerfil").src = rutaImagen(u.Foto_Perfil);
    formContrasena.hidden = u.Tipo_Login !== "Tradicional";
    document.getElementById("accionRol").innerHTML = u.Rol === "Cliente"
        ? `<p class="ayuda">¿Tienes un negocio? Solicita abrir tu tienda en MultiShop.</p><a class="btn btn-soft btn-block" href="solicitarTienda.html"><i class="bi bi-shop"></i>Quiero vender</a>`
        : u.Rol === "Vendedor" ? `<a class="btn btn-soft btn-block" href="vendedor.html"><i class="bi bi-shop-window"></i>Ir a mi tienda</a>`
        : `<a class="btn btn-soft btn-block" href="admin.html"><i class="bi bi-speedometer"></i>Ir a administración</a>`;
    document.getElementById("solicitudes").innerHTML = u.solicitudes.length ? `<hr><p class="ayuda">Mis solicitudes de tienda</p><ul class="pn-filas text-start">` +
        u.solicitudes.map(s => `<li><span>${escaparHtml(s.Nombre_Tienda_Solicitada)}<span class="sec d-block">${escaparHtml(s.Nombre_Categoria)}</span></span>${insigniaEstado(s.Estado)}</li>`).join("") + "</ul>" : "";
}

formPerfil.addEventListener("submit", async e => {
    e.preventDefault();
    const boton = formPerfil.querySelector("button[type=submit]");
    boton.disabled = true;
    const resultado = await api("apiCuenta.php?accion=actualizarPerfil", new FormData(formPerfil));
    boton.disabled = false;
    mostrarMensaje(document.getElementById("mensajePerfil"), resultado.message, resultado.ok ? "" : "error");
    if (resultado.ok) {
        formPerfil.foto.value = "";
        cargarPerfil();
        cargarSesion();
    }
});

formContrasena.addEventListener("submit", async e => {
    e.preventDefault();
    const resultado = await api("apiCuenta.php?accion=cambiarContrasena", Object.fromEntries(new FormData(formContrasena).entries()));
    mostrarMensaje(document.getElementById("mensajeContrasena"), resultado.message, resultado.ok ? "" : "error");
    if (resultado.ok) formContrasena.reset();
});
