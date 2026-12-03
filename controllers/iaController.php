<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

// 'pista' NO está aquí a propósito: las pistas cuestan tokens y pasan por use_hint (TokenController).
$modosPermitidos = ['chat', 'consejo', 'bienvenida', 'comprension', 'celebracion', 'cierre', 'inactividad'];
$modosProactivos = ['bienvenida', 'comprension', 'celebracion', 'cierre', 'inactividad'];

try {
    validarCsrf();
    $usuario = requerirUsuario();
    $db = obtenerConexion();

    $modo = (string) ($_POST['modo'] ?? 'chat');
    if (!in_array($modo, $modosPermitidos, true)) {
        $modo = 'chat';
    }
    $esProactivo = in_array($modo, $modosProactivos, true);

    $mensaje = mb_substr(trim((string) ($_POST['mensaje'] ?? '')), 0, 500, 'UTF-8');
    $temaActual = mb_substr(trim((string) ($_POST['contexto'] ?? 'Plataforma Lógica en juego')), 0, 150, 'UTF-8');
    $contenidoPantalla = mb_substr(trim((string) ($_POST['contenido'] ?? '')), 0, 1500, 'UTF-8');
    $detalle = mb_substr(trim((string) ($_POST['detalle'] ?? '')), 0, 200, 'UTF-8');

    if ($modo === 'chat' && $mensaje === '') {
        throw new InvalidArgumentException('Escribe una pregunta para tu tutor.');
    }

    // Anti-spam: los avisos automáticos tienen su propio contador para no chocar con el chat del estudiante.
    $ahora = time();
    $claveLimite = $esProactivo ? 'ultima_ia_proactiva' : 'ultima_consulta_ia';
    $espera = $esProactivo ? 4 : 3;
    if (($ahora - (int) ($_SESSION[$claveLimite] ?? 0)) < $espera) {
        throw new RuntimeException('Espera un par de segundos antes de enviar otro mensaje.');
    }
    $_SESSION[$claveLimite] = $ahora;

    // Tope por hora y sesión para cuidar la cuota gratuita de Gemini.
    // Un mensaje del chat en modo agente puede gastar varias llamadas a Gemini (hasta 5).
    $ventana = $_SESSION['ia_ventana'] ?? ['inicio' => $ahora, 'n' => 0];
    if ($ahora - (int) $ventana['inicio'] > 3600) {
        $ventana = ['inicio' => $ahora, 'n' => 0];
    }
    if ((int) $ventana['n'] >= 60) {
        throw new RuntimeException('Has hablado mucho con LIPAL por ahora. Descansa un poco y vuelve en un rato 😊');
    }
    $ventana['n'] = (int) $ventana['n'] + 1;
    $_SESSION['ia_ventana'] = $ventana;

    $perfil = (new Usuario($db))->perfil((int) $usuario['id']);
    $edad = (int) ($perfil['age'] ?? 0);
    if ($edad <= 0) {
        $edad = 15; // mismo valor por defecto que usa footer.php
    }

    // Historial: solo roles válidos y textos acotados
    $historialRaw = json_decode((string) ($_POST['historial'] ?? '[]'), true);
    $historial = [];
    foreach (array_slice(is_array($historialRaw) ? $historialRaw : [], -6) as $turno) {
        if (!is_array($turno)) {
            continue;
        }
        $historial[] = [
            'rol' => ($turno['rol'] ?? '') === 'lipal' ? 'lipal' : 'estudiante',
            'texto' => mb_substr(trim((string) ($turno['texto'] ?? '')), 0, 600, 'UTF-8'),
        ];
    }

    $ia = new ServiceIA();
    $resultado = $ia->interactuar($modo, $edad, $mensaje, [
        'titulo' => $temaActual,
        'descripcion' => $contenidoPantalla,
        'historial' => $historial,
        'detalle' => $detalle,
        // El id del estudiante sale de la sesión; la IA nunca lo recibe ni lo elige.
        'herramientas' => new HerramientasLipal($db, (int) $usuario['id']),
    ]);

    $salida = [
        'ok' => true,
        'modo' => $modo,
        'respuesta' => $resultado['texto'],
        'sugerencias' => $resultado['sugerencias'] ?? [],
        'acciones' => $resultado['acciones'] ?? [],
        'mascota' => $resultado['mascota']['nombre'],
        'avatar' => $resultado['mascota']['avatar'],
        'origen' => $resultado['origen'],
    ];
    if (isset($resultado['debug'])) {
        $salida['debug'] = $resultado['debug'];
    }

    echo json_encode($salida, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(400);
    $esMensajeSeguro = $e instanceof InvalidArgumentException || $e instanceof RuntimeException;
    echo json_encode([
        'ok' => false,
        'error' => $esMensajeSeguro ? $e->getMessage() : 'No pude procesar tu mensaje. Intenta de nuevo.',
    ], JSON_UNESCAPED_UNICODE);
}
exit;
