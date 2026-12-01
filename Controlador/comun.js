/* Funciones compartidas por todas las vistas: peticiones al Modelo, sesión, barra de navegación, pie,
   botones flotantes, tarjetas de producto y de tienda, colores de cada tienda (TemaTienda) y modo oscuro.
   El HTML que se genera aquí es el mismo de las vistas Razor del proyecto en C# (_Layout, _TarjetaProducto,
   _TarjetaTienda, _Estrellas), para que el diseño sea idéntico. */

const API = "../Modelo/";
let sesionActual = null;

/* ---------------------------- Tema claro / oscuro ---------------------------- */

// Se aplica antes de dibujar (sin parpadeo). data-theme lo usa el CSS de MultiShop; data-bs-theme, Bootstrap.
function aplicarTema(tema) {
    document.documentElement.setAttribute("data-theme", tema);
    document.documentElement.setAttribute("data-bs-theme", tema);
}
document.documentElement.classList.add("js");
try {
    const temaGuardado = localStorage.getItem("ms-tema");
    aplicarTema(temaGuardado === "dark" ? "dark" : "light");
} catch (e) { aplicarTema("light"); }

function alternarTema() {
    const nuevo = document.documentElement.getAttribute("data-theme") === "dark" ? "light" : "dark";
    aplicarTema(nuevo);
    try { localStorage.setItem("ms-tema", nuevo); } catch (e) { }
    document.querySelectorAll("#btnModoOscuro i").forEach(i => i.className = "bi " + (nuevo === "dark" ? "bi-sun" : "bi-moon-stars"));
}

/* ---------------------------- Peticiones ---------------------------- */

// datos: objeto (se envía como JSON) o FormData (con archivos). Devuelve siempre { ok, status, success, message, data }.
async function api(ruta, datos) {
    const opciones = { credentials: "same-origin" };
    if (datos instanceof FormData) {
        opciones.method = "POST";
        opciones.body = datos;
    } else if (datos !== undefined) {
        opciones.method = "POST";
        opciones.headers = { "Content-Type": "application/json" };
        opciones.body = JSON.stringify(datos);
    }
    try {
        const respuesta = await fetch(API + ruta, opciones);
        const resultado = await respuesta.json();
        if (respuesta.status === 401 && !ruta.startsWith("apiCuenta.php?accion=sesion")) irALogin();
        return { ok: respuesta.ok && resultado.success, status: respuesta.status, ...resultado };
    } catch (error) {
        console.error("Error en la petición:", error);
        return { ok: false, success: false, message: "No se pudo conectar con el servidor. Inténtalo de nuevo." };
    }
}

function irALogin() {
    const volver = encodeURIComponent(location.pathname.split("/").pop() + location.search);
    location.href = "login.html?volver=" + volver;
}

/* ---------------------------- Formato ---------------------------- */

const formatoPesos = new Intl.NumberFormat("es-CO", { style: "currency", currency: "COP", maximumFractionDigits: 0 });
function pesos(valor) {
    return formatoPesos.format(Number(valor) || 0);
}

function escaparHtml(texto) {
    return String(texto ?? "").replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
}

// Las rutas guardadas en la base son relativas a la raíz del proyecto (Assets/img/..., Assets/uploads/...).
function rutaImagen(ruta, respaldo = "Assets/img/LOGO.png") {
    const valor = ruta || respaldo;
    if (/^https?:\/\//.test(valor)) return valor;
    if (valor.startsWith("privado/")) return API + "archivoPrivado.php?ruta=" + encodeURIComponent(valor);
    return "../" + valor.replace(/^\/+/, "");
}

// Para usar dentro de url(...) en un estilo: absoluta, porque una ruta relativa se resolvería contra el CSS.
function urlFondo(ruta) {
    return `url('${new URL(rutaImagen(ruta), location.href).href}')`;
}

function fecha(valor, conHora = false) {
    if (!valor) return "";
    // Una fecha sin hora ("2026-11-09") se toma como hora local, no UTC (si no, en Colombia mostraría el día anterior).
    const texto = String(valor).replace(" ", "T");
    const f = new Date(/^\d{4}-\d{2}-\d{2}$/.test(texto) ? texto + "T00:00" : texto);
    const dia = f.toLocaleDateString("es-CO", { day: "2-digit", month: "2-digit", year: "numeric" });
    return conHora ? dia + " " + f.toLocaleTimeString("es-CO", { hour: "2-digit", minute: "2-digit", hour12: false }) : dia;
}

// Igual que _Estrellas.cshtml: redondeo a medias estrellas.
function estrellas(promedio) {
    const r = Math.round(Number(promedio) * 2) / 2;
    let html = "";
    for (let i = 1; i <= 5; i++) html += `<i class="bi ${r >= i ? "bi-star-fill" : r >= i - 0.5 ? "bi-star-half" : "bi-star"}"></i>`;
    return `<span class="ms-estrellas" role="img" aria-label="${Number(promedio).toFixed(1)} de 5 estrellas">${html}</span>`;
}

function parametro(nombre) {
    return new URLSearchParams(location.search).get(nombre);
}

const ICONOS_CATEGORIA = {
    "Supermercados": "bi-basket", "Moda y calzado": "bi-bag", "Deportes y aire libre": "bi-trophy",
    "Electrónica y tecnología": "bi-laptop", "Hogar y decoración": "bi-lamp", "Farmacias": "bi-capsule",
    "Belleza": "bi-gem", "Restaurantes y gastronomía": "bi-cup-hot"
};
const iconoCategoria = nombre => ICONOS_CATEGORIA[nombre] || "bi-shop";

/* ---------------------------- Mensajes ---------------------------- */

function avisar(texto, tipo = "exito") {
    let contenedor = document.querySelector(".ms-toasts");
    if (!contenedor) {
        contenedor = document.createElement("div");
        contenedor.className = "ms-toasts";
        contenedor.setAttribute("aria-live", "polite");
        document.body.appendChild(contenedor);
    }
    const alerta = document.createElement("div");
    alerta.className = `alert alert-${tipo === "error" ? "danger" : "success"}`;
    alerta.setAttribute("role", tipo === "error" ? "alert" : "status");
    alerta.innerHTML = `<span>${escaparHtml(texto)}</span>`;
    contenedor.appendChild(alerta);
    setTimeout(() => alerta.remove(), tipo === "error" ? 7000 : 4000);
}

// Igual que en Club Acerias: un <p id="mensaje..."> con role="status" bajo el formulario.
function mostrarMensaje(elemento, texto, tipo = "") {
    if (!elemento) return;
    elemento.textContent = texto;
    elemento.dataset.tipo = tipo;
}

function avisarResultado(resultado) {
    if (resultado.message) avisar(resultado.message, resultado.ok ? "exito" : "error");
    return resultado.ok;
}

/* ---------------------------- Colores de tienda (TemaTienda.cs + ColorMath.cs) ---------------------------- */

const ColorMath = {
    hexARgb(hex) {
        const n = parseInt(hex.replace("#", ""), 16);
        return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
    },
    rgbAHex(r, g, b) {
        return "#" + [r, g, b].map(v => Math.round(Math.min(255, Math.max(0, v))).toString(16).padStart(2, "0")).join("").toUpperCase();
    },
    hexAHsl(hex) {
        const [r, g, b] = this.hexARgb(hex).map(v => v / 255);
        const max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min;
        const l = (max + min) / 2;
        let h = 0, s = 0;
        if (d > 1e-9) {
            s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
            if (max === r) h = (g - b) / d + (g < b ? 6 : 0);
            else if (max === g) h = (b - r) / d + 2;
            else h = (r - g) / d + 4;
            h *= 60;
        }
        return { h, s, l };
    },
    hslAHex(h, s, l) {
        h = ((h % 360) + 360) % 360;
        s = Math.min(1, Math.max(0, s));
        l = Math.min(1, Math.max(0, l));
        const c = (1 - Math.abs(2 * l - 1)) * s, x = c * (1 - Math.abs((h / 60) % 2 - 1)), m = l - c / 2;
        const [r, g, b] = h < 60 ? [c, x, 0] : h < 120 ? [x, c, 0] : h < 180 ? [0, c, x] : h < 240 ? [0, x, c] : h < 300 ? [x, 0, c] : [c, 0, x];
        return this.rgbAHex((r + m) * 255, (g + m) * 255, (b + m) * 255);
    },
    luminancia(hex) {
        const canal = v => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
        const [r, g, b] = this.hexARgb(hex);
        return 0.2126 * canal(r) + 0.7152 * canal(g) + 0.0722 * canal(b);
    },
    contraste(a, b) {
        const la = this.luminancia(a), lb = this.luminancia(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    },
    // Ajusta la luminosidad hasta alcanzar el contraste mínimo contra el fondo (WCAG).
    conContraste(h, s, l, fondo, minimo, haciaOscuro) {
        const paso = haciaOscuro ? -0.01 : 0.01;
        let hex = this.hslAHex(h, s, l);
        for (let i = 0; i < 100 && this.contraste(hex, fondo) < minimo; i++) {
            l = Math.min(1, Math.max(0, l + paso));
            hex = this.hslAHex(h, s, l);
            if (l <= 0 || l >= 1) break;
        }
        return hex;
    }
};

const COLOR_POR_DEFECTO = "#8C5A3A";

// Del color que eligió el vendedor se derivan tonos con funciones fijas (accent, deep, soft, wash...), siempre legibles.
function temaTienda(paleta) {
    const original = String(paleta || "").split(",").map(c => c.trim()).find(c => /^#[0-9a-f]{6}$/i.test(c)) || COLOR_POR_DEFECTO;
    const c = ColorMath.hexAHsl(original);
    const sat = tope => Math.min(c.s, tope);
    const M = ColorMath;

    const accent = M.conContraste(c.h, sat(0.62), 0.32, "#FFFFFF", 6.0, true);
    const accentHsl = M.hexAHsl(accent);
    const soft = M.hslAHex(c.h, sat(0.50), 0.89);
    const claro = {
        "--accent": accent,
        "--accent-hover": M.hslAHex(accentHsl.h, accentHsl.s, Math.max(0.08, accentHsl.l - 0.06)),
        "--accent-contrast": "#FFFFFF",
        "--accent-deep": M.hslAHex(c.h, sat(0.50), 0.17),
        "--accent-soft": soft,
        "--accent-soft-text": M.conContraste(c.h, sat(0.60), 0.24, soft, 7.0, true),
        "--accent-wash": M.hslAHex(c.h, sat(0.40), 0.965),
        "--accent-vivid": M.hslAHex(c.h, Math.min(Math.max(c.s, 0.25), 0.85), Math.min(Math.max(c.l, 0.45), 0.62)),
        "--accent-link": M.conContraste(c.h, sat(0.62), 0.32, "#EEF0EA", 6.0, true)
    };
    const dSoft = M.hslAHex(c.h, sat(0.40), 0.22);
    const oscuro = {
        "--accent": M.hslAHex(c.h, sat(0.62), 0.72),
        "--accent-hover": M.hslAHex(c.h, sat(0.62), 0.79),
        "--accent-contrast": M.hslAHex(c.h, sat(0.40), 0.08),
        "--accent-deep": M.hslAHex(c.h, sat(0.38), 0.15),
        "--accent-soft": dSoft,
        "--accent-soft-text": M.conContraste(c.h, sat(0.60), 0.84, dSoft, 7.0, false),
        "--accent-wash": M.hslAHex(c.h, sat(0.30), 0.12),
        "--accent-vivid": M.hslAHex(c.h, Math.min(Math.max(c.s, 0.25), 0.80), 0.62),
        "--accent-link": M.conContraste(c.h, sat(0.62), 0.74, "#14181A", 6.0, false)
    };
    return { claro, oscuro };
}

// Variables --t-* en línea, para tarjetas que muestran el color de OTRA tienda (ComoEstiloEnLinea).
function estiloTienda(paleta) {
    const t = temaTienda(paleta);
    return Object.entries(t.claro).map(([k, v]) => `--t${k.slice(1)}:${v}`)
        .concat(Object.entries(t.oscuro).map(([k, v]) => `--t${k.slice(1)}-dark:${v}`)).join(";");
}

// La tienda manda dentro de su espacio: la barra, los botones y el pie toman su color (AplicarAlLayout).
function aplicarColorTienda(paleta) {
    const t = temaTienda(paleta);
    let estilo = document.getElementById("temaTienda");
    if (!estilo) {
        estilo = document.createElement("style");
        estilo.id = "temaTienda";
        document.head.appendChild(estilo);
    }
    const bloque = vars => Object.entries(vars).map(([k, v]) => `${k}:${v}`).join(";");
    estilo.textContent = `:root{${bloque(t.claro)}}:root[data-theme="dark"]{${bloque(t.oscuro)}}`;
    document.body.classList.add("tema-tienda");
}

/* ---------------------------- Sesión, barra, pie y botones flotantes ---------------------------- */

async function cargarSesion() {
    const resultado = await api("apiCuenta.php?accion=sesion");
    sesionActual = resultado.ok ? resultado.data : null;
    pintarBarra();
    pintarFlotantes();
    pintarPie();
    return sesionActual;
}

// Para las páginas que exigen sesión (y uno de los roles). Devuelve la sesión o redirige.
async function protegerPagina(...roles) {
    const sesion = await cargarSesion();
    if (!sesion) {
        irALogin();
        return null;
    }
    if (roles.length && !roles.includes(sesion.rol)) {
        location.href = "Inicio.html";
        return null;
    }
    return sesion;
}

const OPCIONES_PANEL = {
    vendedor: [
        ["vendedor.html", "bi-grid-1x2", "Resumen"],
        ["vendedorProductos.html", "bi-box-seam", "Productos"],
        ["vendedorVentas.html", "bi-receipt", "Ventas"],
        ["vendedorPanel.html", "bi-bar-chart-line", "Panel de control"],
        ["vendedorCupones.html", "bi-ticket-perforated", "Cupones"],
        ["vendedorAvisos.html", "bi-megaphone", "Avisos"],
        ["vendedorPqrs.html", "bi-chat-square-text", "PQRS"],
        ["vendedorCalificaciones.html", "bi-star", "Calificaciones"],
        ["vendedorMembresia.html", "bi-award", "Membresía"],
        ["vendedorTienda.html", "bi-sliders", "Editar tienda"]
    ],
    admin: [
        ["admin.html", "bi-grid-1x2", "Resumen"],
        ["adminPeticiones.html", "bi-inbox", "Peticiones de tienda"],
        ["adminUsuarios.html", "bi-people", "Usuarios"],
        ["adminTiendas.html", "bi-shop", "Tiendas"],
        ["adminPqrs.html", "bi-chat-square-text", "PQRS de la plataforma"],
        ["adminLogs.html", "bi-journal-text", "Registro de acciones"]
    ]
};

function pintarBarra() {
    const barra = document.getElementById("barraNav");
    if (!barra) return;
    const s = sesionActual;
    const pagina = location.pathname.split("/").pop() || "Inicio.html";
    const actual = (...paginas) => paginas.includes(pagina) ? ' aria-current="page"' : "";
    const menu = (id, icono, texto, opciones) => `<li class="dropdown">
        <button class="ms-nav-link" id="${id}" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi ${icono}"></i>${texto}<i class="bi bi-chevron-down"></i></button>
        <ul class="dropdown-menu">${opciones.map(([p, i, t]) => `<li><a class="dropdown-item" href="${p}"><i class="bi ${i}"></i>${t}</a></li>`).join("")}</ul></li>`;

    let enlacesRol = "";
    if (s?.rol === "Vendedor") enlacesRol = menu("tourMiTienda", "bi-shop-window", "Mi tienda", OPCIONES_PANEL.vendedor);
    if (s?.rol === "Admin") enlacesRol = menu("tourAdminMenu", "bi-speedometer", "Administración", OPCIONES_PANEL.admin);

    const oscuro = document.documentElement.getAttribute("data-theme") === "dark";
    let acciones = `<li><button id="btnModoOscuro" type="button" class="ms-icon-btn" title="Cambiar entre modo claro y oscuro" aria-label="Cambiar entre modo claro y oscuro">
        <i class="bi ${oscuro ? "bi-sun" : "bi-moon-stars"}"></i></button></li>`;
    if (s?.rol === "Cliente") {
        acciones += `<li><a class="ms-icon-btn" href="favoritos.html" title="Favoritos" aria-label="Favoritos"><i class="bi bi-heart"></i></a></li>
            <li><a class="ms-icon-btn" href="carrito.html" title="Carrito" aria-label="Carrito"><i class="bi bi-bag"></i><span class="ms-count" id="contadorCarrito">${s.carrito > 0 ? s.carrito : ""}</span></a></li>`;
    }
    if (s) {
        const foto = s.foto ? `<img src="${rutaImagen(s.foto)}" alt="" class="ms-avatar">` : `<span class="ms-avatar"><i class="bi bi-person"></i></span>`;
        const opcionesCliente = s.rol === "Cliente" ? `
            <li><a class="dropdown-item" href="historial.html"><i class="bi bi-clock-history"></i>Mis pedidos</a></li>
            <li><a class="dropdown-item" href="pqrs.html"><i class="bi bi-file-earmark-text"></i>Mis PQRS</a></li>` : "";
        acciones += `<li class="dropdown">
            <button class="ms-cuenta" id="tourCuenta" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menú de ${escaparHtml(s.nombre + " " + s.apellido)}">
                ${foto}<span class="nombre d-none d-xl-inline">${escaparHtml(s.nombre.split(" ")[0])}</span><i class="bi bi-chevron-down small"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li class="dropdown-header">${escaparHtml(s.nombre + " " + s.apellido)}<br><span class="text-muted">${escaparHtml(s.rol)}</span></li>
                <li><a class="dropdown-item" href="perfil.html"><i class="bi bi-person-gear"></i>Mi cuenta</a></li>
                ${opcionesCliente}
                <li><hr class="dropdown-divider"></li>
                <li><button type="button" class="dropdown-item" id="cerrarSesion"><i class="bi bi-box-arrow-right"></i>Cerrar sesión</button></li>
            </ul></li>`;
    } else {
        acciones += `<li><a class="ms-nav-link" href="login.html"${actual("login.html")}>Iniciar sesión</a></li>
            <li><a class="btn btn-sm ms-btn-nav" href="registro.html">Crear cuenta</a></li>`;
    }

    barra.className = "ms-header";
    barra.innerHTML = `
        <a href="#contenido" class="ms-saltar">Saltar al contenido</a>
        <nav class="ms-navbar" aria-label="Principal">
            <div class="container ms-navbar-in">
                <a class="ms-brand" href="Inicio.html" aria-label="MultiShop, inicio"><img src="../Assets/img/LOGO.png" alt="" width="44" height="44"><span>MultiShop</span></a>
                <button class="ms-menu-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal" aria-controls="menuPrincipal" aria-expanded="false" aria-label="Abrir menú">
                    <i class="bi bi-list"></i>
                </button>
                <div class="collapse ms-nav-collapse" id="menuPrincipal">
                    <ul class="ms-nav-links">
                        <li><a class="ms-nav-link" href="Inicio.html"${actual("Inicio.html")}><i class="bi bi-house-door"></i>Inicio</a></li>
                        <li><a class="ms-nav-link" href="categorias.html"${actual("categorias.html", "tienda.html")}><i class="bi bi-shop"></i>Tiendas</a></li>
                        ${enlacesRol}
                    </ul>
                    <form class="ms-nav-search" role="search" action="buscar.html" method="get">
                        <label class="visually-hidden" for="buscadorGlobal">Buscar productos</label>
                        <input type="search" id="buscadorGlobal" name="q" placeholder="Buscar productos en todas las tiendas" maxlength="60" autocomplete="off"
                            value="${pagina === "buscar.html" ? escaparHtml(parametro("q") || "") : ""}">
                        <i class="bi bi-search" aria-hidden="true"></i>
                    </form>
                    <ul class="ms-nav-actions">${acciones}</ul>
                </div>
            </div>
        </nav>`;

    document.getElementById("btnModoOscuro").addEventListener("click", alternarTema);
    document.getElementById("cerrarSesion")?.addEventListener("click", async () => {
        await api("apiCuenta.php?accion=logout", {});
        location.href = "Inicio.html";
    });
}

function pintarFlotantes() {
    document.querySelectorAll(".ms-fab").forEach(f => f.remove());
    if (!sesionActual || !document.getElementById("barraNav")) return;
    const s = sesionActual;
    document.body.insertAdjacentHTML("beforeend", `
        <a href="mensajes.html" class="ms-fab ms-fab-mensajes" title="Mensajes" aria-label="Mensajes${s.mensajesSinLeer ? ", " + s.mensajesSinLeer + " sin leer" : ""}">
            <i class="bi bi-envelope"></i><span class="ms-fab-badge">${s.mensajesSinLeer > 0 ? Math.min(s.mensajesSinLeer, 99) : ""}</span></a>
        <a href="chat.html" class="ms-fab ms-fab-chat" title="Chat" aria-label="Chat${s.chatSinLeer ? ", " + s.chatSinLeer + " sin leer" : ""}">
            <i class="bi bi-chat-dots"></i><span class="ms-fab-badge">${s.chatSinLeer > 0 ? Math.min(s.chatSinLeer, 99) : ""}</span></a>`);
}

function pintarPie() {
    const pie = document.getElementById("piePagina");
    if (!pie || pie.dataset.listo) return;
    pie.dataset.listo = "1";
    const s = sesionActual;
    const cuenta = s
        ? `<li><a href="perfil.html">Mis datos</a></li>` + (s.rol === "Cliente" ? `<li><a href="historial.html">Mis pedidos</a></li><li><a href="solicitarTienda.html">Quiero vender</a></li>` : "")
        : `<li><a href="login.html">Iniciar sesión</a></li><li><a href="registro.html">Crear cuenta</a></li>`;
    pie.className = "ms-footer";
    pie.innerHTML = `<div class="container">
        <div class="ms-footer-grid">
            <div class="ms-footer-marca">
                <span class="logo"><img src="../Assets/img/LOGO.png" alt="" width="44" height="44">MultiShop</span>
                <p>Todas tus tiendas favoritas, en un solo lugar. Compra en varias tiendas y paga una sola vez.</p>
            </div>
            <nav aria-label="Explorar"><h2>Explorar</h2><ul>
                <li><a href="Inicio.html">Inicio</a></li><li><a href="categorias.html">Todas las tiendas</a></li><li><a href="buscar.html?oferta=1">Ofertas</a></li></ul></nav>
            <nav aria-label="Mi cuenta"><h2>Mi cuenta</h2><ul>${cuenta}</ul></nav>
            <nav aria-label="Ayuda"><h2>Ayuda</h2><ul><li><a href="chat.html">Chat con las tiendas</a></li><li><a href="pqrs.html">Peticiones, quejas y reclamos</a></li></ul></nav>
        </div>
        <div class="ms-footer-pie"><span>&copy; 2026 MultiShop. Proyecto académico ADSO.</span><span>Hecho en Duitama, Boyacá</span></div>
    </div>`;
}

async function refrescarContadores() {
    const resultado = await api("apiCuenta.php?accion=sesion");
    if (!resultado.ok || !resultado.data) return;
    sesionActual = resultado.data;
    const carrito = document.getElementById("contadorCarrito");
    if (carrito) carrito.textContent = sesionActual.carrito > 0 ? sesionActual.carrito : "";
    pintarFlotantes();
}

/* ---------------------------- Tarjetas (_TarjetaProducto y _TarjetaTienda) ---------------------------- */

function precioHtml(vigente, normal, oferta) {
    return `<span class="ms-precio${oferta ? " oferta" : ""}">${pesos(vigente)}${oferta ? `<span class="antes">${pesos(normal)}</span>` : ""}</span>`;
}

function tarjetaProducto(p, mostrarTienda = true) {
    const oferta = Number(p.En_Oferta) === 1;
    const agotado = Number(p.Stock) <= 0;
    const esCliente = sesionActual?.rol === "Cliente";
    const favorito = Number(p.Es_Favorito) === 1;
    const nombre = escaparHtml(p.Nombre_Producto);
    const enlace = `producto.html?id=${p.Id_Producto}`;
    let boton = "";
    if (esCliente && !agotado) {
        boton = Number(p.Tiene_Variantes) === 1
            ? `<a class="btn btn-soft btn-sm ms-pcard-elegir" href="${enlace}" aria-label="Elegir talla o color: ${nombre}">Elegir</a>`
            : `<div class="ms-pcard-add"><button type="button" class="btn btn-ms-primary btn-sm" data-agregar="${p.Id_Producto}" aria-label="Agregar al carrito: ${nombre}"><i class="bi bi-bag-plus"></i></button></div>`;
    }
    return `<div><article class="ms-pcard">
        <div class="ms-pcard-media${p.Imagen ? "" : " sin-foto"}">
            <img src="${rutaImagen(p.Imagen)}" alt="" loading="lazy" decoding="async">
            ${agotado ? `<span class="ms-pcard-etiqueta agotado">Agotado</span>` : oferta ? `<span class="ms-pcard-etiqueta">Oferta</span>` : ""}
        </div>
        ${esCliente ? `<div class="ms-pcard-fav"><button type="button" class="${favorito ? "on" : ""}" data-favorito="${p.Id_Producto}" aria-pressed="${favorito}"
            aria-label="${favorito ? "Quitar de favoritos" : "Guardar en favoritos"}: ${nombre}"><i class="bi ${favorito ? "bi-heart-fill" : "bi-heart"}"></i></button></div>` : ""}
        <div class="ms-pcard-body">
            ${mostrarTienda && p.Nombre_Tienda ? `<a class="ms-pcard-tienda" href="tienda.html?id=${p.Id_Tienda}"><i class="bi bi-shop"></i>${escaparHtml(p.Nombre_Tienda)}</a>` : ""}
            <h3 class="ms-pcard-nombre"><a href="${enlace}">${nombre}</a></h3>
            ${Number(p.Total_Resenas) > 0 ? `<div class="ms-calif">${estrellas(p.Promedio)}<span>${Number(p.Promedio).toFixed(1)} (${p.Total_Resenas})</span></div>` : ""}
            <div class="ms-pcard-pie">${precioHtml(p.Precio_Vigente, p.Precio, oferta)}${boton}</div>
        </div>
    </article></div>`;
}

function tarjetaTienda(t) {
    const icono = iconoCategoria(t.Nombre_Categoria);
    const fondo = t.Fondo_Navbar ? ` style="background-image:${urlFondo(t.Fondo_Navbar)}"` : "";
    return `<div><a class="ms-scard" href="tienda.html?id=${t.Id_Tienda}" style="${estiloTienda(t.Paleta_Colores)}">
        <div class="ms-scard-banner${t.Fondo_Navbar ? "" : " sin-imagen"}"${fondo}><i class="deco bi ${icono}" aria-hidden="true"></i></div>
        <div class="ms-scard-logo"><img src="${rutaImagen(t.Logo)}" alt="" loading="lazy" decoding="async"></div>
        <div class="ms-scard-body">
            <h3>${escaparHtml(t.Nombre_Tienda)}</h3>
            <span class="ms-scard-cat"><i class="bi ${icono}"></i>${escaparHtml(t.Nombre_Categoria)}</span>
            <div class="ms-scard-meta">
                <span>${Number(t.Calificaciones) > 0 ? `<i class="bi bi-star-fill" style="color:var(--star)"></i> ${Number(t.Promedio).toFixed(1)} (${t.Calificaciones})` : "Nueva"}</span>
                <span>${t.Productos} ${Number(t.Productos) === 1 ? "producto" : "productos"}</span>
            </div>
        </div>
    </a></div>`;
}

// Un solo manejador para los botones "Agregar" y "Favorito" de cualquier lista de tarjetas.
document.addEventListener("click", async evento => {
    const agregar = evento.target.closest("[data-agregar]");
    if (agregar) {
        if (!sesionActual) return irALogin();
        agregar.disabled = true;
        const resultado = await api("apiCarrito.php?accion=agregar", { idProducto: Number(agregar.dataset.agregar), cantidad: 1 });
        agregar.disabled = false;
        avisarResultado(resultado);
        if (resultado.ok) refrescarContadores();
        return;
    }
    const favorito = evento.target.closest("[data-favorito]");
    if (favorito) {
        const resultado = await api("apiCliente.php?accion=alternarFavorito", { idProducto: Number(favorito.dataset.favorito) });
        if (resultado.ok) {
            const es = resultado.data.favorito;
            favorito.classList.toggle("on", es);
            favorito.setAttribute("aria-pressed", es);
            favorito.innerHTML = `<i class="bi ${es ? "bi-heart-fill" : "bi-heart"}"></i>`;
            if (!es && favorito.closest("[data-quitar-al-desmarcar]")) favorito.closest(".ms-pcard").parentElement.remove();
        }
        avisarResultado(resultado);
    }
});

// Botones + y − de los selectores de cantidad (.ms-qty).
document.addEventListener("click", evento => {
    const boton = evento.target.closest(".ms-qty [data-qty]");
    if (!boton) return;
    const campo = boton.parentElement.querySelector("input");
    const nuevo = Math.min(Number(campo.max) || 99, Math.max(Number(campo.min) || 1, Number(campo.value) + Number(boton.dataset.qty)));
    if (nuevo !== Number(campo.value)) {
        campo.value = nuevo;
        campo.dispatchEvent(new Event("change", { bubbles: true }));
    }
});

/* ---------------------------- Piezas comunes ---------------------------- */

// Panel del vendedor o del administrador: protege la página, pinta el menú lateral y (vendedor) aplica el color de su tienda.
async function iniciarPanel(tipo, paginaActiva) {
    const sesion = await protegerPagina(tipo === "vendedor" ? "Vendedor" : "Admin");
    if (!sesion) return null;
    if (tipo === "vendedor" && sesion.tienda) aplicarColorTienda(sesion.tienda.Paleta_Colores);
    const actual = paginaActiva || location.pathname.split("/").pop();
    const quien = tipo === "vendedor"
        ? `<img src="${rutaImagen(sesion.tienda?.Logo)}" alt=""><div><b>${escaparHtml(sesion.tienda?.Nombre_Tienda || "Mi tienda")}</b><small>Panel del vendedor</small></div>`
        : `<img src="../Assets/img/LOGO.png" alt=""><div><b>MultiShop</b><small>Administración</small></div>`;
    const lateral = document.getElementById("panelLateral");
    lateral.className = "ms-panel-nav";
    lateral.setAttribute("aria-label", "Menú del panel");
    lateral.innerHTML = `<div class="ms-panel-quien">${quien}</div><ul class="ms-panel-links">` + OPCIONES_PANEL[tipo].map(([pagina, icono, texto]) =>
        `<li><a class="ms-panel-link" href="${pagina}"${pagina === actual ? ' aria-current="page"' : ""}><i class="bi ${icono}"></i>${texto}</a></li>`).join("") + "</ul>";
    return sesion;
}

function vacio(icono, titulo, texto = "", accion = "") {
    return `<div class="ms-vacio"><i class="bi ${icono}"></i><h3>${titulo}</h3>${texto ? `<p>${texto}</p>` : ""}${accion}</div>`;
}

function insigniaEstado(estado) {
    const clases = {
        "Pendiente": "bg-warning", "En proceso": "bg-info", "Finalizado": "bg-success", "Cancelada": "bg-danger", "Respondida": "bg-success",
        "Activa": "bg-success", "Activo": "bg-success", "Bloqueada": "bg-danger", "Bloqueado": "bg-danger", "Aceptada": "bg-success", "Rechazada": "bg-danger",
        "Vigente": "bg-success", "Programado": "bg-info", "Vencido": "bg-secondary", "Agotado": "bg-secondary", "Inactivo": "bg-secondary", "Por confirmar": "bg-warning"
    };
    return `<span class="badge ${clases[estado] || "bg-secondary"}">${escaparHtml(estado)}</span>`;
}

const TEXTO_ENTREGA = { RetiroTienda: "Retiro en tienda", DomicilioPropio: "Domicilio a mi dirección", DomicilioOtro: "Domicilio a otra dirección" };

// Páginas de ingreso y registro (_LayoutAuth): no tienen barra, pero sí el botón de modo oscuro.
document.addEventListener("DOMContentLoaded", () => {
    if (document.getElementById("barraNav")) return;
    const boton = document.getElementById("btnModoOscuro");
    if (!boton) return;
    boton.querySelector("i").className = "bi " + (document.documentElement.getAttribute("data-theme") === "dark" ? "bi-sun" : "bi-moon-stars");
    boton.addEventListener("click", alternarTema);
});
