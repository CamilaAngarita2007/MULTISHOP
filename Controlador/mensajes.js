// Bandeja de avisos de la plataforma (Mensajeria/Index). Abrirla los marca como leídos.
function iconoAviso(texto) {
    const t = texto.toLowerCase();
    if (t.includes("pedido") || t.includes("compra") || t.includes("venta")) return "bi-bag-check";
    if (t.includes("pqrs")) return "bi-chat-square-text";
    if (t.includes("bloque") || t.includes("report")) return "bi-shield-exclamation";
    if (t.includes("tienda")) return "bi-shop";
    return "bi-bell";
}

document.addEventListener("DOMContentLoaded", async () => {
    if (!await protegerPagina()) return;
    const resultado = await api("apiChat.php?accion=bandeja");
    if (!resultado.ok) return avisar(resultado.message, "error");
    document.getElementById("listaMensajes").innerHTML = resultado.data.length ? `<ul class="ms-lista">${resultado.data.map(m => `
        <li class="ms-card ms-aviso">
            <span class="icono" aria-hidden="true"><i class="bi ${iconoAviso(m.Contenido)}"></i></span>
            <div>
                <div class="ms-aviso-cab"><b>${escaparHtml(m.Rol === "Admin" ? "MultiShop" : m.Nombre + " " + m.Apellido)}</b>${Number(m.Leido) === 0 ? '<span class="badge bg-info">Nuevo</span>' : ""}</div>
                <p>${escaparHtml(m.Contenido)}</p>
                <small>${fecha(m.Fecha, true)}</small>
            </div>
        </li>`).join("")}</ul>` : vacio("bi-envelope-open", "No tienes mensajes", "Aquí llegan los avisos de tus pedidos, PQRS y cuenta.");
    refrescarContadores();
});
