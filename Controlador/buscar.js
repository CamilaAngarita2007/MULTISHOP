document.addEventListener("DOMContentLoaded", async () => {
    await cargarSesion();
    const formulario = document.getElementById("formFiltros");

    const categorias = await api("apiCuenta.php?accion=categorias");
    if (categorias.ok) {
        formulario.categoria.innerHTML = `<option value="">Todas</option>` +
            categorias.data.map(c => `<option value="${c.Id_Categoria}">${escaparHtml(c.Nombre_Categoria)}</option>`).join("");
    }

    let irAPagina;
    async function consultar(filtros) {
        const lista = document.getElementById("resultados");
        lista.setAttribute("aria-busy", "true");
        const resultado = await api("apiCatalogo.php?accion=buscar&" + filtros);
        lista.removeAttribute("aria-busy");
        if (!resultado.ok) return avisar(resultado.message, "error");
        const d = resultado.data;
        const q = formulario.q.value.trim();
        document.getElementById("tituloBusqueda").textContent = q ? `Resultados para "${q}"` : (formulario.oferta.checked ? "Ofertas" : "Buscar productos");
        document.getElementById("conteo").textContent = `${d.total} ${d.total === 1 ? "producto" : "productos"} en todas las tiendas`;
        lista.innerHTML = d.productos.length ? `<div class="ms-grid">${d.productos.map(p => tarjetaProducto(p)).join("")}</div>`
            : vacio("bi-search", "No encontramos productos", "Prueba quitando algún filtro o buscando con otras palabras.");
        pintarPaginador(document.getElementById("paginador"), d.pagina, d.totalPaginas, n => { irAPagina(n); scrollTo({ top: 0 }); });
    }
    irAPagina = iniciarFiltros(formulario, consultar);
});
