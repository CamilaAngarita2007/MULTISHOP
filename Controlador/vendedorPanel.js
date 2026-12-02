/* Panel de control con Chart.js: ventas por día, productos más vendidos, estados y métodos de pago. */
const graficas = {};

document.addEventListener("DOMContentLoaded", async () => {
    if (!await iniciarPanel("vendedor")) return;
    const formulario = document.getElementById("formRango");
    formulario.addEventListener("submit", e => { e.preventDefault(); cargarPanel(); });
    formulario.querySelectorAll("[data-dias]").forEach(chip => chip.addEventListener("click", () => {
        const hasta = new Date();
        formulario.hasta.value = hasta.toISOString().slice(0, 10);
        formulario.desde.value = new Date(hasta - (Number(chip.dataset.dias) - 1) * 86400000).toISOString().slice(0, 10);
        formulario.querySelectorAll("[data-dias]").forEach(c => c.classList.toggle("is-active", c === chip));
        cargarPanel();
    }));
    cargarPanel();
});

const token = nombre => getComputedStyle(document.documentElement).getPropertyValue(nombre).trim();

function dibujar(id, configuracion) {
    graficas[id]?.destroy();
    graficas[id] = new Chart(document.getElementById(id), configuracion);
}

async function cargarPanel() {
    const formulario = document.getElementById("formRango");
    const resultado = await api(`apiVendedor.php?accion=panel&desde=${formulario.desde.value}&hasta=${formulario.hasta.value}`);
    if (!resultado.ok) return avisar(resultado.message, "error");
    const d = resultado.data;
    formulario.desde.value = d.desde;
    formulario.hasta.value = d.hasta;
    document.getElementById("estadoRango").textContent = `${fecha(d.desde)} – ${fecha(d.hasta)}`;

    document.getElementById("cifrasPanel").innerHTML = [
        [pesos(d.ventasTotales), "Ventas del periodo"], [d.pedidos, "Pedidos"], [pesos(d.ticketPromedio), "Ticket promedio"],
        [pesos(d.cobrado), "Cobrado (finalizado)"], [d.cancelados, "Cancelados"], [pesos(d.valorInventario), "Valor del inventario"]
    ].map(([v, e]) => `<div class="ms-card ms-stat"><span class="valor">${v}</span><span class="etiqueta">${e}</span></div>`).join("");

    const acento = token("--accent"), vivo = token("--accent-vivid"), suave = token("--accent-soft");
    const paleta = [acento, vivo, token("--salvia-500"), token("--arena-500"), token("--cafe-400"), token("--info")];
    Chart.defaults.color = token("--text-2");
    Chart.defaults.borderColor = token("--line");
    Chart.defaults.font.family = token("--font-body");
    // Respeta "reducir movimiento" del sistema (criterio de accesibilidad del proyecto).
    if (matchMedia("(prefers-reduced-motion: reduce)").matches) Chart.defaults.animation = false;

    dibujar("graficaDias", {
        type: "line",
        data: { labels: d.porDia.map(p => p.etiqueta), datasets: [{ label: "Ventas", data: d.porDia.map(p => p.total), borderColor: acento, backgroundColor: suave, fill: true, tension: .3, pointRadius: 2 }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => pesos(c.parsed.y) } } }, scales: { y: { ticks: { callback: v => pesos(v) } } } }
    });
    dibujar("graficaTop", {
        type: "bar",
        data: { labels: d.topProductos.map(p => p.nombre), datasets: [{ label: "Unidades", data: d.topProductos.map(p => Number(p.unidades)), backgroundColor: acento, borderRadius: 6 }] },
        options: { indexAxis: "y", responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });
    dibujar("graficaEstados", {
        type: "doughnut",
        data: { labels: d.porEstado.map(e => e.nombre), datasets: [{ data: d.porEstado.map(e => Number(e.pedidos)), backgroundColor: paleta, borderColor: token("--surface") }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "bottom" } } }
    });
    dibujar("graficaMetodos", {
        type: "doughnut",
        data: { labels: d.porMetodo.map(e => e.nombre), datasets: [{ data: d.porMetodo.map(e => Number(e.total)), backgroundColor: paleta, borderColor: token("--surface") }] },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "bottom" }, tooltip: { callbacks: { label: c => `${c.label}: ${pesos(c.parsed)}` } } } }
    });

    document.getElementById("bajoStock").innerHTML = d.bajoStock.length ? `<ul class="pn-filas">${d.bajoStock.map(p =>
        `<li><a href="vendedorProducto.html?id=${p.Id_Producto}">${escaparHtml(p.Nombre_Producto)}</a><span class="badge ${Number(p.Stock) === 0 ? "bg-danger" : "bg-warning"}">${p.Stock}</span></li>`).join("")}</ul>`
        : `<p class="pn-vacio-texto">Todo tu inventario tiene más de 5 unidades.</p>`;
    document.getElementById("clientesFrecuentes").innerHTML = d.clientesFrecuentes.length ? `<ul class="pn-filas">${d.clientesFrecuentes.map(c =>
        `<li><span>${escaparHtml(c.Nombre + " " + c.Apellido)}</span><span class="sec">${c.compras} ${Number(c.compras) === 1 ? "compra" : "compras"} · ${pesos(c.total)}</span></li>`).join("")}</ul>`
        : `<p class="pn-vacio-texto">Aún no tienes clientes frecuentes.</p>`;
}