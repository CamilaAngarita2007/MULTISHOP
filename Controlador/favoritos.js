document.addEventListener("DOMContentLoaded", async () => {
    if (!await protegerPagina("Cliente")) return;
    const resultado = await api("apiCliente.php?accion=favoritos");
    if (!resultado.ok) return avisar(resultado.message, "error");
    document.getElementById("listaFavoritos").innerHTML = resultado.data.length
        ? `<div class="ms-grid" data-quitar-al-desmarcar>${resultado.data.map(p => tarjetaProducto(p)).join("")}</div>`
        : vacio("bi-heart", "Aún no tienes favoritos", "Toca el corazón de cualquier producto para guardarlo aquí.", '<a class="btn btn-ms-primary" href="buscar.html">Explorar productos</a>');
});
