<?php
declare(strict_types=1);

/**
 * Herramientas que LIPAL puede usar como agente.
 *
 * Reglas de seguridad (pensadas para estudiantes menores de edad):
 * - El id del estudiante sale SIEMPRE de la sesión; el modelo de IA nunca lo decide.
 * - Solo hay herramientas de LECTURA y de PROPUESTA: LIPAL puede mostrar un botón,
 *   pero quien actúa es el estudiante al pulsarlo. LIPAL no cambia notas, tokens ni progreso.
 * - Nunca se devuelven respuestas correctas de ejercicios o cuestionarios.
 * - Cada resultado se recorta para no inflar el prompt.
 */
final class HerramientasLipal
{
    // Debe coincidir con $costo en TokenController::usarPista().
    public const COSTO_PISTA = 12;
    private const MAX_ACCIONES = 3;

    /** @var list<array<string,mixed>> */
    private array $acciones = [];
    /** @var list<string> */
    private array $llamadas = [];

    public function __construct(private readonly PDO $db, private readonly int $usuarioId)
    {
    }

    /** Botones que el navegador mostrará al estudiante. */
    public function acciones(): array
    {
        return $this->acciones;
    }

    /** Nombres de las herramientas que se usaron en este mensaje (para caché y depuración). */
    public function llamadas(): array
    {
        return $this->llamadas;
    }

    public function reiniciar(): void
    {
        $this->acciones = [];
        $this->llamadas = [];
    }

    /** Declaración de herramientas en el formato de function calling de Gemini. */
    public function declaraciones(): array
    {
        $entero = static fn (string $descripcion): array => ['type' => 'integer', 'description' => $descripcion];

        return [[
            'functionDeclarations' => [
                [
                    'name' => 'ver_mi_progreso',
                    'description' => 'Devuelve el avance real del estudiante: lecciones y módulos completados, porcentaje, puntos, insignias y tokens disponibles.',
                ],
                [
                    'name' => 'listar_modulos',
                    'description' => 'Lista los módulos publicados con su id, dificultad, número de lecciones y cuántas lleva completadas el estudiante.',
                ],
                [
                    'name' => 'ver_lecciones_modulo',
                    'description' => 'Lista las lecciones de un módulo indicando cuáles completó el estudiante y cuál es la siguiente pendiente.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['modulo_id' => $entero('Id del módulo (se obtiene con listar_modulos).')],
                        'required' => ['modulo_id'],
                    ],
                ],
                [
                    'name' => 'leer_leccion',
                    'description' => 'Devuelve un resumen del texto de una lección para poder explicarla o repasarla.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['leccion_id' => $entero('Id de la lección (se obtiene con ver_lecciones_modulo).')],
                        'required' => ['leccion_id'],
                    ],
                ],
                [
                    'name' => 'ver_actividades_modulo',
                    'description' => 'Lista los cuestionarios y ejercicios de un módulo (sin respuestas).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['modulo_id' => $entero('Id del módulo.')],
                        'required' => ['modulo_id'],
                    ],
                ],
                [
                    'name' => 'ver_mi_historial',
                    'description' => 'Muestra los últimos resultados del estudiante en cuestionarios y ejercicios, útil para saber qué conviene repasar.',
                ],
                [
                    'name' => 'proponer_navegacion',
                    'description' => 'Muestra al estudiante un botón para ir a una página. El estudiante decide si lo pulsa. '
                        . 'Destinos: modulos, progreso, perfil (sin id); modulo, leccion, actividad (con id).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'destino' => [
                                'type' => 'string',
                                'enum' => ['modulos', 'progreso', 'perfil', 'modulo', 'leccion', 'actividad'],
                                'description' => 'Página a la que se ofrece ir.',
                            ],
                            'id' => $entero('Id del módulo, lección o actividad. Omitir en modulos, progreso y perfil.'),
                        ],
                        'required' => ['destino'],
                    ],
                ],
                [
                    'name' => 'proponer_pista',
                    'description' => 'Muestra un botón para que el estudiante canjee una pista de IA de un ejercicio (cuesta tokens). '
                        . 'El estudiante decide si la usa. No sirve para cuestionarios.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => ['actividad_id' => $entero('Id del ejercicio.')],
                        'required' => ['actividad_id'],
                    ],
                ],
            ],
        ]];
    }

    /** Ejecuta una herramienta pedida por el modelo. Nunca lanza excepciones: devuelve un arreglo. */
    public function ejecutar(string $nombre, array $args): array
    {
        $this->llamadas[] = $nombre;

        try {
            return match ($nombre) {
                'ver_mi_progreso' => $this->verMiProgreso(),
                'listar_modulos' => $this->listarModulos(),
                'ver_lecciones_modulo' => $this->verLeccionesModulo((int) ($args['modulo_id'] ?? 0)),
                'leer_leccion' => $this->leerLeccion((int) ($args['leccion_id'] ?? 0)),
                'ver_actividades_modulo' => $this->verActividadesModulo((int) ($args['modulo_id'] ?? 0)),
                'ver_mi_historial' => $this->verMiHistorial(),
                'proponer_navegacion' => $this->proponerNavegacion($args),
                'proponer_pista' => $this->proponerPista((int) ($args['actividad_id'] ?? 0)),
                default => ['error' => 'Herramienta no disponible.'],
            };
        } catch (Throwable $e) {
            error_log('[HerramientasLipal] ' . $nombre . ': ' . $e->getMessage());
            return ['error' => 'No se pudo consultar esa información ahora.'];
        }
    }

    // ───────── Lectura ─────────

    private function verMiProgreso(): array
    {
        $progreso = new Progreso($this->db);
        $resumen = $progreso->resumen($this->usuarioId);
        $insignias = array_map(
            static fn (array $b): string => (string) $b['name'],
            array_slice($progreso->insignias($this->usuarioId), 0, 5)
        );

        return [
            'lecciones_totales' => (int) $resumen['total_lessons'],
            'lecciones_completadas' => (int) $resumen['completed_lessons'],
            'modulos_completados' => (int) $resumen['completed_modules'],
            'porcentaje_avance' => (int) $resumen['completion_percentage'],
            'puntos' => (int) $resumen['points'],
            'insignias_total' => (int) $resumen['badges'],
            'ultimas_insignias' => $insignias,
            'tokens' => (new Token($this->db))->obtenerSaldo($this->usuarioId),
        ];
    }

    private function listarModulos(): array
    {
        $modulos = [];
        foreach (array_slice((new Modulo($this->db))->listarPublicados($this->usuarioId), 0, 30) as $m) {
            $modulos[] = [
                'id' => (int) $m['id'],
                'titulo' => (string) $m['title'],
                'descripcion' => $this->corto((string) $m['description'], 140),
                'dificultad' => (string) $m['difficulty'],
                'minutos' => (int) $m['estimated_minutes'],
                'lecciones' => (int) $m['lesson_count'],
                'completadas' => (int) $m['completed_lessons'],
            ];
        }
        return ['modulos' => $modulos];
    }

    private function verLeccionesModulo(int $moduloId): array
    {
        $modulo = (new Modulo($this->db))->buscarPorId($moduloId);
        if (!$modulo) {
            return ['error' => 'No existe ese módulo.'];
        }

        $siguiente = null;
        $lista = [];
        foreach ((new Leccion($this->db))->listarPorModulo($moduloId, $this->usuarioId) as $l) {
            $hecha = (bool) $l['is_completed'];
            if (!$hecha && $siguiente === null) {
                $siguiente = (int) $l['id'];
            }
            $lista[] = [
                'id' => (int) $l['id'],
                'titulo' => (string) $l['title'],
                'minutos' => (int) $l['estimated_minutes'],
                'completada' => $hecha,
            ];
        }

        return ['modulo' => (string) $modulo['title'], 'lecciones' => $lista, 'siguiente_leccion_id' => $siguiente];
    }

    private function leerLeccion(int $leccionId): array
    {
        $leccion = (new Leccion($this->db))->buscar($leccionId);
        if (!$leccion) {
            return ['error' => 'No existe esa lección.'];
        }

        return [
            'titulo' => (string) $leccion['title'],
            'modulo' => (string) $leccion['module_title'],
            'contenido' => $this->corto((string) $leccion['content'], 1500),
        ];
    }

    private function verActividadesModulo(int $moduloId): array
    {
        if (!(new Modulo($this->db))->buscarPorId($moduloId)) {
            return ['error' => 'No existe ese módulo.'];
        }

        $actividades = [];
        foreach ((new Modulo($this->db))->actividades($moduloId) as $a) {
            $actividades[] = [
                'id' => (int) $a['id'],
                'tipo' => $a['type'] === 'quiz' ? 'cuestionario' : 'ejercicio',
                'titulo' => (string) $a['title'],
                'descripcion' => $this->corto((string) $a['description'], 120),
                'intentos_maximos' => (int) $a['max_attempts'],
                'nota_para_aprobar' => (int) $a['passing_score'],
            ];
        }
        return ['actividades' => $actividades];
    }

    private function verMiHistorial(): array
    {
        $historial = [];
        foreach ((new Progreso($this->db))->historial($this->usuarioId, 8) as $h) {
            $historial[] = [
                'actividad' => (string) $h['activity_title'],
                'tipo' => (string) $h['kind'],
                'puntaje' => (int) $h['score'] . ' de ' . (int) $h['max_score'],
                'porcentaje' => (int) $h['percentage'],
                'intento' => (int) $h['attempt_number'],
                'fecha' => substr((string) $h['created_at'], 0, 10),
            ];
        }
        return ['historial' => $historial];
    }

    // ───────── Propuestas (botones que el estudiante decide pulsar) ─────────

    private function proponerNavegacion(array $args): array
    {
        $destino = (string) ($args['destino'] ?? '');
        $id = (int) ($args['id'] ?? 0);

        switch ($destino) {
            case 'modulos':
                $url = rutaPagina('modulos');
                $etiqueta = 'Ver los módulos';
                break;
            case 'progreso':
                $url = rutaPagina('progreso');
                $etiqueta = 'Ver mi progreso';
                break;
            case 'perfil':
                $url = rutaPagina('perfil');
                $etiqueta = 'Ir a mi perfil';
                break;
            case 'modulo':
                $modulo = (new Modulo($this->db))->buscarPorId($id);
                if (!$modulo) {
                    return ['error' => 'No existe ese módulo.'];
                }
                $url = rutaPagina('detalle_modulo', ['module' => $id]);
                $etiqueta = 'Ir al módulo: ' . $modulo['title'];
                break;
            case 'leccion':
                $leccion = (new Leccion($this->db))->buscar($id);
                if (!$leccion) {
                    return ['error' => 'No existe esa lección.'];
                }
                $url = rutaPagina('leccion', ['lesson' => $id]);
                $etiqueta = 'Ir a la lección: ' . $leccion['title'];
                break;
            case 'actividad':
                $consulta = $this->db->prepare('SELECT id, type, title FROM activities WHERE id = :id AND is_published = 1');
                $consulta->execute(['id' => $id]);
                $actividad = $consulta->fetch();
                if (!$actividad) {
                    return ['error' => 'No existe esa actividad.'];
                }
                $pagina = $actividad['type'] === 'quiz' ? 'cuestionario' : 'ejercicio';
                $url = rutaPagina($pagina, ['activity' => $id]);
                $etiqueta = 'Ir a: ' . $actividad['title'];
                break;
            default:
                return ['error' => 'Destino no válido.'];
        }

        return $this->agregarAccion([
            'tipo' => 'ir',
            'etiqueta' => $this->corto($etiqueta, 70),
            'url' => $url,
        ]);
    }

    private function proponerPista(int $actividadId): array
    {
        $actividad = (new Ejercicio($this->db))->buscar($actividadId);
        if (!$actividad) {
            return ['error' => 'No existe ese ejercicio o es un cuestionario (los cuestionarios no tienen pistas).'];
        }

        $saldo = (new Token($this->db))->obtenerSaldo($this->usuarioId);
        if ($saldo < self::COSTO_PISTA) {
            return ['ok' => false, 'motivo' => 'El estudiante no tiene tokens suficientes.', 'tokens' => $saldo, 'costo' => self::COSTO_PISTA];
        }

        $resultado = $this->agregarAccion([
            'tipo' => 'pista',
            'etiqueta' => $this->corto('💡 Pista: ' . $actividad['title'], 60) . ' (' . self::COSTO_PISTA . ' tokens)',
            'actividad_id' => $actividadId,
            'costo' => self::COSTO_PISTA,
        ]);

        return $resultado + ['costo' => self::COSTO_PISTA, 'tokens' => $saldo];
    }

    private function agregarAccion(array $accion): array
    {
        foreach ($this->acciones as $existente) {
            if (($existente['url'] ?? $existente['actividad_id'] ?? null) === ($accion['url'] ?? $accion['actividad_id'] ?? null)
                && $existente['tipo'] === $accion['tipo']) {
                return ['ok' => true, 'nota' => 'Ese botón ya se mostró.'];
            }
        }
        if (count($this->acciones) >= self::MAX_ACCIONES) {
            return ['ok' => false, 'motivo' => 'Ya hay suficientes botones; no ofrezcas más.'];
        }

        $this->acciones[] = $accion;
        return ['ok' => true, 'nota' => 'El estudiante verá un botón. Dile en una frase qué hace; no digas que ya lo hiciste.'];
    }

    private function corto(string $texto, int $max): string
    {
        $limpio = trim((string) preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        return mb_strlen($limpio, 'UTF-8') > $max ? mb_substr($limpio, 0, $max - 1, 'UTF-8') . '…' : $limpio;
    }
}
