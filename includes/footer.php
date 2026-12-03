<?php
declare(strict_types=1);
$usuarioLipal = function_exists('usuarioActual') ? usuarioActual() : null;
$esEjercicio = ($paginaActual ?? ($_GET['page'] ?? '')) === 'ejercicio';

if ($usuarioLipal && !$esEjercicio):
    $tieneEdad = isset($usuarioLipal['age']) && $usuarioLipal['age'] !== null;
    $edadLipal = $tieneEdad ? (int) $usuarioLipal['age'] : 15;
    $perfilLipal = ServiceIA::obtenerPerfilPorEdad($edadLipal);

    // Estilos dinámicos según rango de edad
    $clasesHeader = match ($perfilLipal['tema_css']) {
        'tema-infantil' => 'bg-gradient-to-r from-amber-400 to-orange-500 text-white',
        'tema-gamer'    => 'bg-gradient-to-r from-violet-600 to-indigo-700 text-white',
        default         => 'bg-gradient-to-r from-[#0051d5] to-[#000f3f] text-white',
    };

    $clasesBordeBurbuja = match ($perfilLipal['tema_css']) {
        'tema-infantil' => 'ring-4 ring-orange-400',
        'tema-gamer'    => 'ring-4 ring-violet-500',
        default         => 'ring-4 ring-[#0051d5]',
    };

    $clasesTextoChat = $perfilLipal['tema_css'] === 'tema-infantil' ? 'text-base leading-relaxed' : 'text-sm';

    // Saludo inicial según la etapa (el nombre se arma aquí en PHP; nunca se envía a la IA)
    $nombreEstudiante = escapar($usuarioLipal['name']);
    $nombreLipal = escapar($perfilLipal['nombre']);
    $saludoLipal = match ($perfilLipal['tema_css']) {
        'tema-infantil' => "¡Hola <strong>{$nombreEstudiante}</strong>! 👋 Soy <strong>{$nombreLipal}</strong>. ¡Vamos a aprender jugando!",
        'tema-gamer'    => "¡Hola <strong>{$nombreEstudiante}</strong>! 🎮 Soy <strong>{$nombreLipal}</strong>. ¿Listo para la misión de hoy?",
        default         => "¡Hola <strong>{$nombreEstudiante}</strong>! 👋 Soy <strong>{$nombreLipal}</strong>, tu tutor de aprendizaje. ¿En qué te ayudo hoy?",
    };
?>

<!-- Botón flotante de LIPAL (mascota libre sin círculo, más grande) -->
<button id="btn-lipal" type="button" onclick="toggleLipal()"
    aria-label="Abrir chat con <?= escapar($perfilLipal['nombre']) ?>"
    title="Habla con <?= escapar($perfilLipal['nombre']) ?>"
    class="fixed bottom-4 right-4 z-40 flex h-36 w-36 items-center justify-center bg-transparent p-0 transition-transform duration-200 hover:scale-110 focus:outline-none">
    <img src="<?= escapar($perfilLipal['avatar']) ?>"
         alt="<?= escapar($perfilLipal['nombre']) ?>"
         class="h-full w-full object-contain drop-shadow-[0_10px_14px_rgba(0,0,0,0.45)]">
    <!-- Punto de aviso cuando LIPAL tiene un mensaje nuevo -->
    <span id="lipal-aviso" class="absolute right-5 top-3 hidden h-5 w-5 animate-bounce rounded-full bg-red-500 ring-2 ring-white" aria-hidden="true"></span>
</button>

<!-- Ventana flotante del chat -->
<div id="ventana-lipal" data-voz="<?= $perfilLipal['activar_voz'] ? 'true' : 'false' ?>"
    class="fixed bottom-24 right-6 z-50 hidden w-[380px] max-w-[92vw] flex-col overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-2xl">

    <!-- Cabecera -->
    <div class="flex items-center justify-between p-4 <?= $clasesHeader ?>">
        <div class="flex items-center gap-3">
            <img src="<?= escapar($perfilLipal['avatar']) ?>" alt="LIPAL" class="h-11 w-11 rounded-full bg-white p-1 object-contain shadow-sm">
            <div>
                <h3 class="font-extrabold leading-tight"><?= escapar($perfilLipal['nombre']) ?></h3>
                <p class="text-xs opacity-90">
                    <?= escapar($perfilLipal['subtitulo']) ?><?= $tieneEdad ? " · {$edadLipal} años" : '' ?>
                </p>
            </div>
        </div>
        <div class="flex items-center gap-1">
            <button id="btn-silencio-lipal" type="button" onclick="alternarSilencioLipal()"
                aria-label="Activar o silenciar los avisos de LIPAL" title="Avisos de LIPAL"
                class="flex h-8 w-8 items-center justify-center rounded-full text-white/90 transition hover:bg-white/20">🔔</button>
            <button type="button" onclick="toggleLipal()" aria-label="Cerrar tutor"
                class="flex h-8 w-8 items-center justify-center rounded-full text-white/90 transition hover:bg-white/20">✕</button>
        </div>
    </div>

    <!-- Aviso si aún no registra su edad -->
    <?php if (!$tieneEdad): ?>
    <div class="border-b border-amber-200 bg-amber-50 px-4 py-2 text-xs text-amber-900">
        💡 Agrega tu edad en <a href="<?= escapar(rutaPagina('perfil')) ?>" class="font-bold underline">Mi perfil</a> para adaptar a LIPAL a tu nivel.
    </div>
    <?php endif; ?>

    <!-- Cuerpo del chat -->
    <div id="lipal-mensajes" class="flex h-80 flex-col gap-3 overflow-y-auto bg-[#f8f9ff] p-4 <?= $clasesTextoChat ?>">
        <div class="self-start rounded-2xl rounded-tl-none border border-slate-100 bg-white p-3 text-slate-800 shadow-sm">
            <?= $saludoLipal ?>
        </div>

        <!-- Sugerencias rápidas -->
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="enviarRapidaLipal('Dame un consejo de estudio para esta sección')"
                class="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100">
                💡 Dame un consejo
            </button>
            <button type="button" onclick="enviarRapidaLipal('Explícame este tema paso a paso')"
                class="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100">
                Explícame un tema
            </button>
            <button type="button" onclick="enviarRapidaLipal('Dame un ejercicio de práctica')"
                class="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100">
                Dame ejercicios
            </button>
        </div>
    </div>

    <!-- Pie de envío -->
    <div class="flex items-center gap-2 border-t border-slate-200 bg-white p-3">
        <?= campoCsrf() ?>
        <input id="input-lipal" type="text" maxlength="500" placeholder="Escribe tu duda, tema o módulo..."
            onkeypress="if(event.key==='Enter') enviarMensajeLipal()"
            class="flex-1 rounded-full border border-slate-300 px-4 py-2 text-sm text-slate-800 outline-none focus:border-[#0051d5]">
        <button id="btn-enviar-lipal" type="button" onclick="enviarMensajeLipal()" aria-label="Enviar"
            class="flex h-10 w-10 items-center justify-center rounded-full bg-[#0051d5] font-bold text-white transition hover:bg-blue-700 disabled:opacity-50">
            ➤
        </button>
    </div>
</div>

<script>
/* ───────── Ventana y utilidades ───────── */
function ventanaLipalAbierta() {
    return !document.getElementById('ventana-lipal').classList.contains('hidden');
}

function toggleLipal() {
    const ventana = document.getElementById('ventana-lipal');
    ventana.classList.toggle('hidden');
    ventana.classList.toggle('flex');
    if (ventanaLipalAbierta()) {
        document.getElementById('lipal-aviso').classList.add('hidden');
        document.getElementById('input-lipal').focus();
        const caja = document.getElementById('lipal-mensajes');
        caja.scrollTop = caja.scrollHeight;
    }
}

function enviarRapidaLipal(texto) {
    document.getElementById('input-lipal').value = texto;
    enviarMensajeLipal();
}

function leerVozLipal(texto) {
    const ventana = document.getElementById('ventana-lipal');
    if (ventana.dataset.voz === 'true' && 'speechSynthesis' in window) {
        window.speechSynthesis.cancel();
        const textoLimpio = texto.replace(/[*#_`~]/g, '');
        const locucion = new SpeechSynthesisUtterance(textoLimpio);
        locucion.lang = 'es-MX';
        locucion.rate = 0.95;
        window.speechSynthesis.speak(locucion);
    }
}

/* ───────── Avisos del acompañante (silenciar / activar) ───────── */
function lipalSilenciado() {
    try { return localStorage.getItem('lipal_silencio') === '1'; } catch (e) { return false; }
}

function actualizarBotonSilencioLipal() {
    const btn = document.getElementById('btn-silencio-lipal');
    if (!btn) return;
    const silenciado = lipalSilenciado();
    btn.textContent = silenciado ? '🔕' : '🔔';
    btn.title = silenciado ? 'Avisos de LIPAL desactivados' : 'Avisos de LIPAL activados';
}

function alternarSilencioLipal() {
    try { localStorage.setItem('lipal_silencio', lipalSilenciado() ? '0' : '1'); } catch (e) {}
    actualizarBotonSilencioLipal();
}
actualizarBotonSilencioLipal();

/* ───────── Memoria breve de la conversación en la pestaña ───────── */
let historialLipal = JSON.parse(sessionStorage.getItem('historial_lipal') || '[]');

function guardarHistorialLipal(rol, texto) {
    historialLipal.push({ rol, texto });
    if (historialLipal.length > 8) historialLipal = historialLipal.slice(-8);
    sessionStorage.setItem('historial_lipal', JSON.stringify(historialLipal));
}

function limpiarChatLipal() {
    historialLipal = [];
    sessionStorage.removeItem('historial_lipal');
    const caja = document.getElementById('lipal-mensajes');
    caja.innerHTML = `
        <div class="self-start rounded-2xl rounded-tl-none border border-slate-100 bg-white p-3 text-slate-800 shadow-sm">
            Conversación reiniciada. 🔄 ¿Sobre qué parte de esta lección quieres platicar?
        </div>`;
}

/* ───────── Burbujas y petición al servidor ───────── */
// Solo se aceptan rutas internas que empiecen con una sola "/" (las crea el servidor con rutaPagina()).
function urlSeguraLipal(url) {
    return typeof url === 'string' && url.startsWith('/') && !url.startsWith('//');
}

// Botones que LIPAL propone. LIPAL no actúa sola: el estudiante decide si los pulsa.
function crearBotonAccionLipal(acc) {
    const clases = 'rounded-full bg-[#0051d5] px-3 py-1.5 text-left text-xs font-bold text-white shadow-sm transition hover:bg-blue-700 disabled:opacity-60';

    if (acc.tipo === 'ir' && urlSeguraLipal(acc.url)) {
        const enlace = document.createElement('a');
        enlace.href = acc.url;
        enlace.className = clases;
        enlace.textContent = '➜ ' + acc.etiqueta;
        return enlace;
    }

    const boton = document.createElement('button');
    boton.type = 'button';
    boton.className = clases;
    boton.textContent = acc.etiqueta;
    if (acc.tipo === 'pista') {
        boton.onclick = () => canjearPistaLipal(acc.actividad_id, boton);
    } else {
        boton.disabled = true;
    }
    return boton;
}

// Canjea una pista con el flujo que ya existe (use_hint, 12 tokens). Pide confirmar con un segundo toque.
async function canjearPistaLipal(actividadId, boton) {
    if (boton.dataset.confirmar !== '1') {
        boton.dataset.confirmar = '1';
        boton.dataset.original = boton.textContent;
        boton.textContent = '¿Seguro? Toca otra vez para gastar tokens';
        setTimeout(() => {
            if (!boton.disabled) {
                boton.dataset.confirmar = '0';
                boton.textContent = boton.dataset.original;
            }
        }, 6000);
        return;
    }

    boton.disabled = true;
    boton.textContent = 'Pidiendo la pista...';

    const datos = new FormData();
    datos.append('action', 'use_hint');
    datos.append('activity_id', String(actividadId));
    const csrf = document.querySelector('#ventana-lipal input[name="csrf_token"]');
    if (csrf) datos.append('csrf_token', csrf.value);

    try {
        const res = await fetch(window.location.href, { method: 'POST', body: datos });
        const r = await res.json();
        if (!res.ok || !r.ok) throw new Error(r.error || 'No se pudo canjear la pista.');

        boton.textContent = '✔ Pista canjeada';
        crearBurbujaLipal(r.pista + '\n\n(Te quedan ' + r.saldo + ' tokens)', []);
        guardarHistorialLipal('lipal', r.pista);
    } catch (e) {
        boton.disabled = false;
        boton.dataset.confirmar = '0';
        boton.textContent = boton.dataset.original || 'Reintentar';
        crearBurbujaLipal(e.message || 'No se pudo canjear la pista.', []);
    }
}

function crearBurbujaLipal(texto, sugerencias, acciones) {
    const caja = document.getElementById('lipal-mensajes');
    const burbuja = document.createElement('div');
    burbuja.className = 'self-start rounded-2xl rounded-tl-none border border-slate-100 bg-white p-3 text-slate-800 shadow-sm whitespace-pre-line max-w-[88%]';
    burbuja.textContent = texto;
    caja.appendChild(burbuja);

    if (Array.isArray(acciones) && acciones.length > 0) {
        const filaAcciones = document.createElement('div');
        filaAcciones.className = 'flex flex-col items-start gap-1.5';
        acciones.forEach(acc => filaAcciones.appendChild(crearBotonAccionLipal(acc)));
        caja.appendChild(filaAcciones);
    }

    // Preguntas de seguimiento como botones
    if (Array.isArray(sugerencias) && sugerencias.length > 0) {
        const fila = document.createElement('div');
        fila.className = 'flex flex-wrap gap-1.5 mt-1';
        sugerencias.forEach(sug => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100';
            btn.textContent = sug;
            btn.onclick = () => enviarRapidaLipal(sug);
            fila.appendChild(btn);
        });
        caja.appendChild(fila);
    }
    caja.scrollTop = caja.scrollHeight;
}

// Lo que el estudiante está viendo: prioriza los párrafos visibles en pantalla.
function datosPantallaLipal() {
    const tituloPantalla = document.querySelector('h1')?.innerText || document.title;
    const todos = Array.from(document.querySelectorAll('main p'))
        .filter(p => p.innerText.trim().length > 25);
    const visibles = todos.filter(p => {
        const r = p.getBoundingClientRect();
        return r.bottom > 0 && r.top < window.innerHeight;
    });
    const elegidos = (visibles.length > 0 ? visibles : todos).slice(0, 6);
    return { tituloPantalla, parrafos: elegidos.map(p => p.innerText.trim()).join('\n') };
}

async function pedirLipal({ modo, mensaje = '', detalle = '' }) {
    const { tituloPantalla, parrafos } = datosPantallaLipal();
    const csrfInput = document.querySelector('#ventana-lipal input[name="csrf_token"]');

    const datos = new FormData();
    datos.append('modo', modo);
    datos.append('mensaje', mensaje);
    datos.append('contexto', tituloPantalla);
    datos.append('contenido', parrafos);
    datos.append('historial', JSON.stringify(historialLipal));
    if (detalle) datos.append('detalle', detalle);
    if (csrfInput) datos.append('csrf_token', csrfInput.value);

    const res = await fetch('index.php?page=ia', { method: 'POST', body: datos });
    return await res.json();
}

async function enviarMensajeLipal() {
    const input = document.getElementById('input-lipal');
    const btnEnviar = document.getElementById('btn-enviar-lipal');
    const caja = document.getElementById('lipal-mensajes');
    const mensaje = input.value.trim();
    if (!mensaje) return;

    const burbujaUser = document.createElement('div');
    burbujaUser.className = 'self-end rounded-2xl rounded-tr-none bg-[#0051d5] p-3 text-white shadow-sm max-w-[85%]';
    burbujaUser.textContent = mensaje;
    caja.appendChild(burbujaUser);
    guardarHistorialLipal('estudiante', mensaje);

    input.value = '';
    input.disabled = true;
    btnEnviar.disabled = true;

    const burbujaCargando = document.createElement('div');
    burbujaCargando.className = 'self-start rounded-2xl rounded-tl-none border border-slate-100 bg-white p-3 text-slate-400 italic shadow-sm';
    burbujaCargando.textContent = 'Pensando...';
    caja.appendChild(burbujaCargando);
    caja.scrollTop = caja.scrollHeight;

    try {
        const modo = mensaje.toLowerCase().includes('consejo') ? 'consejo' : 'chat';
        const data = await pedirLipal({ modo, mensaje });
        burbujaCargando.remove();

        const respuestaFinal = data.respuesta || data.error || 'No pude responder en este momento.';
        crearBurbujaLipal(respuestaFinal, data.sugerencias, data.acciones);
        if (data.ok) guardarHistorialLipal('lipal', respuestaFinal);
        if (data.debug) console.warn('[LIPAL debug]', data.debug);

        leerVozLipal(respuestaFinal);
    } catch (error) {
        burbujaCargando.remove();
        const burbujaError = document.createElement('div');
        burbujaError.className = 'self-start rounded-2xl bg-red-50 p-3 text-red-600';
        burbujaError.textContent = 'Error de conexión al intentar hablar con LIPAL.';
        caja.appendChild(burbujaError);
    } finally {
        input.disabled = false;
        btnEnviar.disabled = false;
        input.focus();
        caja.scrollTop = caja.scrollHeight;
    }
}

/* ───────── Acompañante: LIPAL interviene por eventos ───────── */
const LIPAL_UNA_VEZ = ['bienvenida', 'comprension', 'cierre', 'inactividad'];
const LIPAL_MAX_AVISOS = 4;
let lipalAvisosEnPagina = 0;
let lipalEventoEnCurso = false;

function eventoVistoLipal(clave) {
    try { return (JSON.parse(sessionStorage.getItem('lipal_eventos') || '[]')).includes(clave); } catch (e) { return false; }
}

function marcarEventoLipal(clave) {
    try {
        const lista = JSON.parse(sessionStorage.getItem('lipal_eventos') || '[]');
        lista.push(clave);
        sessionStorage.setItem('lipal_eventos', JSON.stringify(lista.slice(-60)));
    } catch (e) {}
}

// modo: bienvenida | comprension | celebracion | cierre | inactividad
// (las pistas cuestan tokens y se piden con el botón de pista, no con eventos)
async function eventoLipal(modo, detalle = '') {
    if (lipalSilenciado() || lipalAvisosEnPagina >= LIPAL_MAX_AVISOS) return;
    if (lipalEventoEnCurso) return;

    const clave = modo + '|' + location.search;
    if (LIPAL_UNA_VEZ.includes(modo) && eventoVistoLipal(clave)) return;

    lipalEventoEnCurso = true;
    try {
        const data = await pedirLipal({ modo, detalle });
        if (!data.ok) return; // los avisos automáticos fallan en silencio
        if (data.debug) console.warn('[LIPAL debug]', data.debug);

        if (LIPAL_UNA_VEZ.includes(modo)) marcarEventoLipal(clave);
        lipalAvisosEnPagina++;

        crearBurbujaLipal(data.respuesta, data.sugerencias);
        guardarHistorialLipal('lipal', data.respuesta);

        if (ventanaLipalAbierta()) {
            leerVozLipal(data.respuesta);
        } else {
            document.getElementById('lipal-aviso').classList.remove('hidden');
        }
    } catch (e) {
        /* sin conexión: no molestar al estudiante */
    } finally {
        lipalEventoEnCurso = false;
    }
}

// Otros scripts (ejercicios.js, cuestionarios.js...) pueden llamar: LIPAL.evento('celebracion', 'Acertó a la primera')
window.LIPAL = { evento: eventoLipal, abrir: toggleLipal };

(function iniciarAcompananteLipal() {
    const esLeccion = new URLSearchParams(location.search).get('page') === 'leccion';
    if (!esLeccion) return;

    // 1) Bienvenida poco después de abrir la lección
    setTimeout(() => eventoLipal('bienvenida'), 3000);

    // 2) Pregunta de comprensión a la mitad y cierre al llegar al final
    let mitad = false, fin = false;
    function avance() {
        const doc = document.documentElement;
        const max = doc.scrollHeight - doc.clientHeight;
        if (max < 300) return 0; // páginas cortas: sin eventos por scroll
        return doc.scrollTop / max;
    }
    window.addEventListener('scroll', () => {
        const p = avance();
        if (!mitad && p > 0.5) { mitad = true; eventoLipal('comprension'); }
        if (!fin && p > 0.95) { fin = true; eventoLipal('cierre'); }
    }, { passive: true });

    // 3) Ayuda suave tras 90 s sin actividad
    let temporizador;
    const reiniciar = () => {
        clearTimeout(temporizador);
        temporizador = setTimeout(() => eventoLipal('inactividad'), 90000);
    };
    ['mousemove', 'keydown', 'scroll', 'touchstart', 'click'].forEach(ev =>
        window.addEventListener(ev, reiniciar, { passive: true })
    );
    reiniciar();
})();
</script>
<?php endif; ?>
<!-- Cierra la estructura HTML abierta por la plantilla de encabezado. -->
</body>
</html>
