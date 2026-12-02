<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Models\Estudiante;
use App\Models\Tablas\Annlectivo;
use App\Models\Tablas\Institucion;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use Codedge\Fpdf\Fpdf\Fpdf;

class CalificacionesPorAsignaturaController extends Controller
{
    /**
     * Muestra la vista principal de calificación por asignatura con los años lectivos activos.
     */
    public function index()
    {
        $ann_lectivo = Annlectivo::where('estatus', true)
            ->orderBy('nombre', 'desc')
            ->get();

        if (!$ann_lectivo) {
            $ann_lectivo = collect();
        }

        return view('CalificacionPorAsignatura.index', compact('ann_lectivo'));
    }

    /**
     * Carga las secciones y grados asignados al docente, o todos si es Usuario Global.
     */
    public function getSecciones(Request $request)
    {
        $user = Auth::user();
        $esGlobal = $user && $user->hasAnyRole(['Super Admin', 'Administrador']);
        $codigo_personal = $user->codigo_personal;
        $codigo_annlectivo = $request->codigo_ann;

        $query = DB::table('carga_docente')
            ->distinct()
            ->join('bachillerato_ciclo', 'carga_docente.codigo_bachillerato', '=', 'bachillerato_ciclo.codigo')
            ->join('grado_ano', 'carga_docente.codigo_grado', '=', 'grado_ano.codigo')
            ->join('seccion', 'carga_docente.codigo_seccion', '=', 'seccion.codigo')
            ->select(
                'carga_docente.codigo_grado',
                'carga_docente.codigo_seccion',
                DB::raw("CONCAT(
                    carga_docente.codigo_grado, 
                    carga_docente.codigo_seccion, 
                    carga_docente.codigo_turno, 
                    carga_docente.codigo_bachillerato,
                    carga_docente.codigo_ann_lectivo
                ) as codigo_compuesto"),
                DB::raw("CONCAT(grado_ano.nombre, ' ', seccion.nombre, ' - ', bachillerato_ciclo.nombre) as nombre_mostrar")
            )
            ->where('carga_docente.codigo_ann_lectivo', '=', $codigo_annlectivo);

        if (!$esGlobal) {
            $query->where('carga_docente.codigo_docente', '=', $codigo_personal);
        }

        $secciones = $query->orderBy('carga_docente.codigo_grado', 'asc')
            ->orderBy('carga_docente.codigo_seccion', 'asc')
            ->get();

        return response()->json($secciones->map(function ($item) {
            return [
                'codigo' => $item->codigo_compuesto,
                'nombre' => $item->nombre_mostrar
            ];
        }));
    }

    /**
     * Carga las asignaturas de la sección seleccionada (filtradas por docente o globales).
     */
    public function getAsignaturas(Request $request)
    {
        $user = Auth::user();
        $esGlobal = $user && $user->hasAnyRole(['Super Admin', 'Administrador']);
        $codigo_personal = $user->codigo_personal;
        $v = $request->codigo_seccion;

        $query = DB::table('carga_docente')
            ->distinct()
            ->join('asignatura', 'carga_docente.codigo_asignatura', '=', 'asignatura.codigo')
            ->select('asignatura.codigo', 'asignatura.nombre', 'asignatura.codigo_area', 'asignatura.codigo_cc')
            ->where('carga_docente.codigo_grado', '=', substr($v, 0, 2))
            ->where('carga_docente.codigo_seccion', '=', substr($v, 2, 2))
            ->where('carga_docente.codigo_turno', '=', substr($v, 4, 2))
            ->where('carga_docente.codigo_bachillerato', '=', substr($v, 6, 2))
            ->where('carga_docente.codigo_ann_lectivo', '=', substr($v, 8, 2));

        if (!$esGlobal) {
            $query->where('carga_docente.codigo_docente', '=', $codigo_personal);
        }

        $asignaturas = $query->orderBy('asignatura.codigo', 'asc')->get();

        return response()->json($asignaturas);
    }

    /**
     * Obtiene los períodos habilitados para la modalidad y año lectivo según el calendario.
     */
    public function getPeriodosHabilitados(Request $request)
    {
        $codigo_ann = $request->codigo_ann;
        $fullCodigoSeccion = $request->codigo_seccion;
        $codigo_modalidad = substr($fullCodigoSeccion, 6, 2);

        $hoy = \Carbon\Carbon::now()->format('Y-m-d');

        $periodos = DB::table('periodo_calendario as pc')
            ->join('catalogo_periodo as cp', function ($join) {
                $join->on(DB::raw('CAST(cp.codigo AS INTEGER)'), '=', DB::raw('CAST(pc.codigo_periodo AS INTEGER)'));
            })
            ->select('cp.codigo', 'cp.descripcion', 'pc.fecha_desde', 'pc.fecha_registro_academico')
            ->where('pc.codigo_annlectivo', $codigo_ann)
            ->where('pc.codigo_modalidad', $codigo_modalidad)
            ->whereDate('pc.fecha_desde', '<=', $hoy)
            ->whereDate('pc.fecha_registro_academico', '>=', $hoy)
            ->orderBy('cp.codigo', 'asc')
            ->get();

        return response()->json([
            'status'   => 'success',
            'hoy'      => $hoy,
            'periodos' => $periodos
        ]);
    }

    /**
     * Busca estudiantes matriculados y sus notas según modalidad, período, recuperación o módulo.
     */
    public function buscarEstudiantes(Request $request)
    {
        $periodo = $request->periodo;
        $codigo_ann = $request->codigo_ann_lectivo;

        $codigo_combinado = trim($request->codigo_asignatura);
        $conteo = strlen($codigo_combinado);
        $codigo_asignatura = "";

        if ($conteo == 4) {
            $codigo_asignatura = substr($codigo_combinado, 0, 2);
        } elseif ($conteo == 6 || $conteo == 8) {
            $codigo_asignatura = substr($codigo_combinado, 0, 4);
        } else {
            $codigo_asignatura = substr($codigo_combinado, 0, 3);
        }

        $grado     = $request->codigo_grado;
        $seccion   = $request->codigo_seccion;
        $turno     = $request->codigo_turno;
        $modalidad = $request->codigo_modalidad;

        // 1. Obtener calificación mínima desde catalogo_periodos
        $configPeriodo = DB::table('catalogo_periodos')
            ->where('codigo_modalidad', $modalidad)
            ->first();

        $calificacionMinima = ($configPeriodo && $configPeriodo->calificacion_minima > 0)
            ? $configPeriodo->calificacion_minima
            : 5;

        // 2. Detectar período de recuperación (6 o 7) y asignatura modular
        $esRecuperacion = in_array($periodo, ['6', '7']);

        $asignaturaInfo = DB::table('asignatura')
            ->where(DB::raw('RTRIM(codigo)'), $codigo_asignatura)
            ->select(DB::raw('RTRIM(codigo_cc) as codigo_cc'))
            ->first();

        $esModular = ($asignaturaInfo && $asignaturaInfo->codigo_cc == '04' && $modalidad == '15');

        $nombreSql = DB::raw("
            TRIM(
                REGEXP_REPLACE(
                    CONCAT(
                        COALESCE(NULLIF(TRIM(al.apellido_paterno), ''), ''), 
                        ' ', 
                        COALESCE(NULLIF(TRIM(al.apellido_materno), ''), ''), 
                        ', ', 
                        COALESCE(NULLIF(TRIM(al.nombre_completo), ''), '')
                    ),
                    '\s+', ' ', 'g'
                )
            ) as nombre_completo
        ");

        if ($esModular) {
            $selectColumnas = [
                'al.id_alumno as codigo_alumno',
                $nombreSql,
                'al.codigo_nie',
                'am.id_alumno_matricula as codigo_matricula',
                'n.nota_final as nota_p'
            ];
        } elseif ($esRecuperacion) {
            $colRecup = ($periodo == '6') ? 'n.recuperacion' : 'n.nota_recuperacion_2';

            $selectColumnas = [
                'al.id_alumno as codigo_alumno',
                $nombreSql,
                'al.codigo_nie',
                'am.id_alumno_matricula as codigo_matricula',
                'n.nota_final',
                "{$colRecup} as nota_recuperacion"
            ];
        } else {
            $col1 = "nota_a1_{$periodo}";
            $col2 = "nota_a2_{$periodo}";
            $col3 = "nota_a3_{$periodo}";
            $colR = "nota_r_{$periodo}";
            $colP = "nota_p_p_{$periodo}";

            $selectColumnas = [
                'al.id_alumno as codigo_alumno',
                $nombreSql,
                'al.codigo_nie',
                'am.id_alumno_matricula as codigo_matricula',
                "n.{$col1} as nota_a1",
                "n.{$col2} as nota_a2",
                "n.{$col3} as nota_a3",
                "n.{$colR} as nota_r",
                "n.{$colP} as nota_p",
                'n.nota_final'
            ];
        }

        $query = DB::table('alumno as al')
            ->join('alumno_matricula as am', 'al.id_alumno', '=', 'am.codigo_alumno')
            ->join('nota as n', function ($join) use ($codigo_asignatura) {
                $join->on('am.id_alumno_matricula', '=', 'n.codigo_matricula')
                    ->where('n.codigo_asignatura', '=', $codigo_asignatura);
            })
            ->where('am.codigo_ann_lectivo', $codigo_ann)
            ->where('am.codigo_bach_o_ciclo', $modalidad)
            ->where('am.codigo_grado', $grado)
            ->where('am.codigo_seccion', $seccion)
            ->where('am.codigo_turno', $turno)
            ->where('am.retirado', false);

        if ($esRecuperacion) {
            $query->where('n.nota_final', '<', $calificacionMinima);
        }

        $estudiantes = $query->select($selectColumnas)
            ->orderByRaw("LOWER(TRIM(COALESCE(al.apellido_paterno, al.apellido_materno, ''))) ASC")
            ->get();

        return response()->json([
            'status'              => 'success',
            'es_modular'          => $esModular,
            'es_recuperacion'     => $esRecuperacion,
            'periodo'             => $periodo,
            'calificacion_minima' => $calificacionMinima,
            'estudiantes'         => $estudiantes
        ]);
    }

    /**
     * Guarda en lote las calificaciones de períodos regulares, recuperación o módulos.
     */
    public function guardarTodas(Request $request)
    {
        try {
            $notas = $request->input('notas');
            $periodo = $request->input('periodo');
            $codigo_modalidad = $request->input('codigo_modalidad');

            $codigo_combinado = trim($request->input('codigo_asignatura'));
            $conteo = strlen($codigo_combinado);
            $codigo_asignatura = "";

            if ($conteo == 4) {
                $codigo_asignatura = substr($codigo_combinado, 0, 2);
            } elseif ($conteo == 6 || $conteo == 8) {
                $codigo_asignatura = substr($codigo_combinado, 0, 4);
            } else {
                $codigo_asignatura = substr($codigo_combinado, 0, 3);
            }

            $asignaturaInfo = DB::table('asignatura')
                ->where(DB::raw('RTRIM(codigo)'), $codigo_asignatura)
                ->select(DB::raw('RTRIM(codigo_cc) as codigo_cc'))
                ->first();

            $esModular = ($asignaturaInfo && $asignaturaInfo->codigo_cc == '04' && $codigo_modalidad == '15');

            foreach ($notas as $n) {
                // 1. Recuperación 1 (6) o 2 (7)
                if (in_array($periodo, ['6', '7'])) {
                    $columnaRecup = ($periodo == '6') ? 'recuperacion' : 'nota_recuperacion_2';
                    $valorRecup = floatval($n['nota_recuperacion'] ?? 0);

                    if ($valorRecup < 0 || $valorRecup > 10) {
                        return response()->json([
                            'status'  => 'error',
                            'message' => 'Error: La nota de recuperación debe estar entre 0.0 y 10.0'
                        ], 422);
                    }

                    DB::table('nota')->updateOrInsert(
                        [
                            'codigo_matricula'  => $n['codigo_matricula'],
                            'codigo_asignatura' => $codigo_asignatura
                        ],
                        [
                            $columnaRecup => $valorRecup,
                            'updated_at'  => now()
                        ]
                    );
                }
                // 2. Módulos (Concepto '04' en Modalidad '15')
                elseif ($esModular) {
                    $nota_m = isset($n['nota_modular']) ? intval($n['nota_modular']) : 0;

                    if (!in_array($nota_m, [0, 1, 2, 3, 4, 5], true)) {
                        return response()->json([
                            'status'  => 'error',
                            'message' => 'Error: Las calificaciones modulares deben ser números enteros de 1 a 5, o 0.'
                        ], 422);
                    }

                    DB::table('nota')->updateOrInsert(
                        [
                            'codigo_matricula'  => $n['codigo_matricula'],
                            'codigo_asignatura' => $codigo_asignatura
                        ],
                        [
                            'nota_final' => $nota_m,
                            'nota_p_p_1' => 0,
                            'nota_p_p_2' => 0,
                            'nota_p_p_3' => 0,
                            'nota_p_p_4' => 0,
                            'updated_at' => now()
                        ]
                    );
                }
                // 3. Períodos tradicionales (1 al 5)
                else {
                    $nota_a1 = floatval($n['nota_a1']);
                    $nota_a2 = floatval($n['nota_a2']);
                    $nota_a3 = floatval($n['nota_a3']);
                    $nota_r  = floatval($n['nota_r']);

                    $a1_calculo = $nota_a1;
                    $a2_calculo = $nota_a2;

                    if ($nota_r > 0) {
                        if ($nota_a1 <= $nota_a2) {
                            if ($nota_r > $nota_a1) {
                                $a1_calculo = $nota_r;
                            }
                        } else {
                            if ($nota_r > $nota_a2) {
                                $a2_calculo = $nota_r;
                            }
                        }
                    }

                    $promedio_calculado = ($a1_calculo * 0.35) + ($a2_calculo * 0.35) + ($nota_a3 * 0.30);
                    $promedio_p = round($promedio_calculado, 1);

                    $columnas = [
                        "nota_a1_{$periodo}"  => $nota_a1,
                        "nota_a2_{$periodo}"  => $nota_a2,
                        "nota_a3_{$periodo}"  => $nota_a3,
                        "nota_r_{$periodo}"   => $nota_r,
                        "nota_p_p_{$periodo}" => $promedio_p,
                        'updated_at'          => now()
                    ];

                    DB::table('nota')->updateOrInsert(
                        [
                            'codigo_matricula'  => $n['codigo_matricula'],
                            'codigo_asignatura' => $codigo_asignatura
                        ],
                        $columnas
                    );

                    $divisor = ($codigo_modalidad >= '11' && $codigo_modalidad <= '14') ? 4 : 3;
                    $this->actualizarNotaFinalGlobal($n['codigo_matricula'], $codigo_asignatura, $divisor);
                }
            }

            return response()->json(['status' => 'success', 'message' => 'Calificaciones registradas exitosamente.']);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Recalcula la nota final anual según la cantidad de períodos de la modalidad.
     */
    private function actualizarNotaFinalGlobal($matricula, $asignatura, $divisor)
    {
        $registro = DB::table('nota as n')
            ->join('alumno_matricula as am', 'am.id_alumno_matricula', '=', 'n.codigo_matricula')
            ->where('n.codigo_matricula', $matricula)
            ->where(DB::raw('RTRIM(n.codigo_asignatura)'), trim($asignatura))
            ->select('n.*', DB::raw('RTRIM(am.codigo_bach_o_ciclo) as codigo_modalidad'))
            ->first();

        if (!$registro) {
            return;
        }

        $asignaturaInfo = DB::table('asignatura')
            ->where(DB::raw('RTRIM(codigo)'), trim($asignatura))
            ->select(DB::raw('RTRIM(codigo_cc) as codigo_cc'))
            ->first();

        // Protección para módulos: no sobreescribir nota_final
        if ($asignaturaInfo && $asignaturaInfo->codigo_cc == '04' && $registro->codigo_modalidad == '15') {
            return;
        }

        $catalogoPeriodo = DB::table('catalogo_periodos')
            ->where('codigo_modalidad', $registro->codigo_modalidad)
            ->first();

        $cantidad_periodos = ($catalogoPeriodo && $catalogoPeriodo->cantidad_periodos > 0)
            ? $catalogoPeriodo->cantidad_periodos
            : $divisor;

        $suma = ($registro->nota_p_p_1 ?? 0) +
                ($registro->nota_p_p_2 ?? 0) +
                ($registro->nota_p_p_3 ?? 0) +
                ($registro->nota_p_p_4 ?? 0) +
                ($registro->nota_p_p_5 ?? 0);

        $nota_final = ($cantidad_periodos > 0) ? ($suma / $cantidad_periodos) : 0;

        DB::table('nota')
            ->where('id_notas', $registro->id_notas)
            ->update(['nota_final' => round($nota_final, 0)]);
    }

    /**
     * Envía las boletas de calificaciones en PDF por correo electrónico usando PHPMailer.
     */
    public function enviarCorreosMasivos(Request $request)
    {
        try {
            $request->validate([
                'estudiantes'             => 'required|array',
                'estudiantes.*.email'     => 'required|email',
                'estudiantes.*.datos_pdf' => 'required|string',
                'codigo_institucion'      => 'required|string',
            ]);

            $institucion = Institucion::where('id_institucion', $request->codigo_institucion)->first();
            if (!$institucion) {
                return response()->json(['status' => 'error', 'message' => 'Institución no encontrada.'], 404);
            }

            foreach ($request->estudiantes as $estudianteData) {
                $emailDestino = $estudianteData['email'];
                $datosPdfString = $estudianteData['datos_pdf'];

                // Actualizar correo del estudiante si está vacío
                try {
                    $partesPdf = explode('-', $datosPdfString);
                    if (isset($partesPdf[1])) {
                        $codigo_alumno = $partesPdf[1];
                        $alumno = Estudiante::where('id_alumno', $codigo_alumno)->first();

                        if ($alumno && trim($alumno->direccion_email ?? '') === '') {
                            $alumno->direccion_email = $emailDestino;
                            $alumno->save();
                            Log::info("Email actualizado para alumno ID {$codigo_alumno} a {$emailDestino}");
                        }
                    }
                } catch (\Exception $updateException) {
                    Log::error("Error al actualizar email para datos {$datosPdfString}: " . $updateException->getMessage());
                }

                $mail = new PHPMailer(true);

                try {
                    $mail->isSMTP();
                    $mail->Host       = 'smtp.gmail.com';
                    $mail->SMTPAuth   = true;
                    $mail->Username   = 'coed.10391@gmail.com';
                    $mail->Password   = 'vpdcqqxrwbncehkq';
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port       = 587;

                    $mail->setFrom('coed.10391@gmail.com', convertirTexto($institucion->nombre_institucion));
                    // Nota: actualmente apunta a correo de prueba; cambiar a $estudianteData['email'] en producción
                    $mail->addAddress('carlos.wilfredo.cerna@clases.edu.sv');

                    $pdfOutput = $this->generarBoletaPdf($estudianteData['datos_pdf'], 'string');

                    $mail->isHTML(true);
                    $mail->Subject = 'Boleta de Calificaciones - ' . convertirTexto($institucion->nombre_institucion);
                    $mail->Body    = "Estimado estudiante,<br><br>Adjuntamos su boleta de calificaciones.<br><br>Atentamente,<br>" . $institucion->nombre_institucion;
                    $mail->AltBody = "Estimado estudiante, adjuntamos su boleta de calificaciones.";

                    $mail->addStringAttachment($pdfOutput, 'Boleta.pdf', 'base64', 'application/pdf');
                    $mail->send();
                } catch (PHPMailerException $e) {
                    Log::error("PHPMailer no pudo enviar a {$estudianteData['email']}. Error: {$mail->ErrorInfo}");
                }
            }

            return response()->json([
                'status'  => 'success',
                'message' => '¡' . count($request->estudiantes) . ' correos han sido procesados por PHPMailer!'
            ]);
        } catch (\Exception $e) {
            Log::error('Error general en enviarCorreosMasivos: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Genera la Boleta de Calificaciones en PDF usando FPDF.
     */
    private function generarBoletaPdf($datosPdfString, $accion = "ver")
    {
        Log::info('Iniciando generación de PDF (FPDF) para: ' . $datosPdfString);

        try {
            $fpdf = new Fpdf('L', 'mm', 'Letter');
            $fpdf->SetMargins(15, 5, 5);
            $fpdf->SetAutoPageBreak(true, 5);
            $fpdf->SetX(30);

            $EstudianteMatricula = explode("-", $datosPdfString);
            if (count($EstudianteMatricula) < 7) {
                Log::error('Error PDF (FPDF): String de datos incompleto.', $EstudianteMatricula);
                throw new \Exception('String de datos incompleto.');
            }

            $codigo_nie = $EstudianteMatricula[0];
            $codigo_alumno = $EstudianteMatricula[1];
            $codigo_matricula = $EstudianteMatricula[2];
            $codigo_gradoseccionturnomodalidad = $EstudianteMatricula[3];
            $codigo_modalidad = substr($codigo_gradoseccionturnomodalidad, 6, 2);
            $codigo_turno = substr($codigo_gradoseccionturnomodalidad, 4, 2);
            $codigo_seccion = substr($codigo_gradoseccionturnomodalidad, 2, 2);
            $codigo_grado = substr($codigo_gradoseccionturnomodalidad, 0, 2);
            $codigo_annlectivo = $EstudianteMatricula[4];
            $codigo_institucion = $EstudianteMatricula[5];

            // Catálogo Área Asignatura
            $catalogo_area_asignatura_codigo = [];
            $catalogo_area_asignatura_area = [];
            $catalogo_area_basica = true;
            $catalogo_area_formativa = true;
            $catalogo_area_tecnica = true;
            $catalogo_area_complementaria = true;
            $catalogo_area_cc = true;

            $CatalogoAreaAsignatura = DB::table('catalogo_area_asignatura')->select('codigo', 'descripcion')->get();
            foreach ($CatalogoAreaAsignatura as $response_area) {
                $catalogo_area_asignatura_codigo[] = trim($response_area->codigo);
                $catalogo_area_asignatura_area[] = trim($response_area->descripcion);
            }

            // Asignaturas del Grado
            $AsignacionAsignatura = DB::table('a_a_a_bach_o_ciclo as aaa')
                ->join('asignatura as a', 'a.codigo', '=', 'aaa.codigo_asignatura')
                ->select('aaa.orden', 'a.nombre as nombre_asignatura', 'a.codigo as codigo_asignatura', 'a.codigo_cc as concepto_calificacion', 'a.codigo_area')
                ->where([
                    ['codigo_bach_o_ciclo', '=', $codigo_modalidad],
                    ['codigo_grado', '=', $codigo_grado],
                    ['codigo_ann_lectivo', '=', $codigo_annlectivo],
                ])->orderBy('aaa.orden', 'asc')->get();

            $datos_asignatura = ["codigo" => [], "nombre" => [], "concepto" => [], "codigo_area" => []];
            $fila_array_asignatura = 0;
            foreach ($AsignacionAsignatura as $response_i) {
                $datos_asignatura["codigo"][$fila_array_asignatura] = trim($response_i->codigo_asignatura);
                $datos_asignatura["nombre"][$fila_array_asignatura] = mb_convert_encoding(trim($response_i->nombre_asignatura), "ISO-8859-1", "UTF-8");
                $datos_asignatura["concepto"][$fila_array_asignatura] = trim($response_i->concepto_calificacion);
                $datos_asignatura["codigo_area"][$fila_array_asignatura] = trim($response_i->codigo_area);
                $fila_array_asignatura++;
            }

            // Encargado del Grado
            $nombre_personal = '';
            $firma_docente = '';
            $EncargadoGrado = DB::table('encargado_grado as eg')
                ->join('personal as p', 'p.id_personal', '=', 'eg.codigo_docente')
                ->select('p.id_personal', 'p.firma', DB::raw("TRIM(CONCAT(BTRIM(p.nombres), CAST(' ' AS VARCHAR), BTRIM(p.apellidos))) as full_name"))
                ->where([
                    ['codigo_bachillerato', '=', $codigo_modalidad],
                    ['codigo_grado', '=', $codigo_grado],
                    ['codigo_ann_lectivo', '=', $codigo_annlectivo],
                    ['codigo_seccion', '=', $codigo_seccion],
                    ['codigo_turno', '=', $codigo_turno],
                    ['encargado', '=', 'true'],
                ])->orderBy('p.id_personal', 'asc')->first();

            if ($EncargadoGrado) {
                $nombre_personal = mb_convert_encoding(trim($EncargadoGrado->full_name), "ISO-8859-1", "UTF-8");
                $firma_docente = trim($EncargadoGrado->firma);
            }

            // Información de la Institución
            $EstudianteInformacionInstitucion = DB::table('informacion_institucion as inf')
                ->leftJoin('personal as p', 'p.id_personal', '=', DB::raw("CAST(inf.nombre_director AS INTEGER)"))
                ->select(
                    'inf.id_institucion',
                    'inf.codigo_institucion',
                    'inf.nombre_institucion',
                    'inf.telefono_uno',
                    'inf.logo_uno',
                    'inf.direccion_institucion',
                    'inf.nombre_director',
                    'inf.logo_dos',
                    'inf.logo_tres',
                    DB::raw("TRIM(CONCAT(BTRIM(p.nombres), CAST(' ' AS VARCHAR), BTRIM(p.apellidos))) as full_name")
                )
                ->where('inf.id_institucion', '=', $codigo_institucion)
                ->orderBy('inf.id_institucion', 'asc')
                ->first();

            if (!$EstudianteInformacionInstitucion) {
                throw new \Exception("Institución no encontrada.");
            }

            $nombre_institucion = mb_convert_encoding(trim($EstudianteInformacionInstitucion->nombre_institucion), 'ISO-8859-1', 'UTF-8');
            $nombre_director = mb_convert_encoding(trim($EstudianteInformacionInstitucion->full_name), 'ISO-8859-1', 'UTF-8');
            $codigo_institucion_infra = trim($EstudianteInformacionInstitucion->codigo_institucion);
            $logo_uno_path = public_path('img/' . trim($EstudianteInformacionInstitucion->logo_uno));
            $firma_director_path = public_path('img/' . trim($EstudianteInformacionInstitucion->logo_dos));
            $sello_direccion_path = public_path('img/' . trim($EstudianteInformacionInstitucion->logo_tres));

            // Datos del Estudiante y Notas
            $EstudianteBoleta = DB::table('alumno as a')
                ->join('alumno_matricula AS am', 'a.id_alumno', '=', 'am.codigo_alumno')
                ->join('nota AS n', 'am.id_alumno_matricula', '=', 'n.codigo_matricula')
                ->join('bachillerato_ciclo AS bach', 'bach.codigo', '=', 'am.codigo_bach_o_ciclo')
                ->join('grado_ano AS gr', 'gr.codigo', '=', 'am.codigo_grado')
                ->join('seccion AS sec', 'sec.codigo', '=', 'am.codigo_seccion')
                ->join('turno AS tur', 'tur.codigo', '=', 'am.codigo_turno')
                ->join('asignatura AS asig', 'asig.codigo', '=', 'n.codigo_asignatura')
                ->join('ann_lectivo AS ann', 'ann.codigo', '=', 'am.codigo_ann_lectivo')
                ->select(
                    'a.*',
                    'am.*',
                    'n.*',
                    'bach.nombre AS nombre_modalidad',
                    'gr.nombre as nombre_grado',
                    'sec.nombre as nombre_seccion',
                    'tur.nombre as nombre_turno',
                    'asig.codigo_area',
                    'ann.nombre as nombre_annlectivo',
                    'a.direccion_email as correo_estudiante',
                    DB::raw("TRIM(CONCAT(BTRIM(a.nombre_completo), CAST(' ' AS VARCHAR), BTRIM(a.apellido_paterno), CAST(' ' AS VARCHAR), BTRIM(a.apellido_materno))) as full_nombres_apellidos")
                )
                ->where('n.codigo_matricula', '=', $codigo_matricula)
                ->orderBy('n.orden', 'asc')
                ->get();

            if ($EstudianteBoleta->isEmpty()) {
                throw new \Exception("Notas no encontradas.");
            }

            $fpdf->AddPage();
            $fpdf->SetFont('Arial', 'B', 9);
            $fpdf->SetX(30);

            $fila = 1;
            $alto_cell = ['5'];
            $ancho_cell = ['60', '6', '30', '30', '180'];
            $nombre_completo = '';

            foreach ($EstudianteBoleta as $response) {
                if ($fila == 1) {
                    $nombre_completo = convertirTexto(trim($response->full_nombres_apellidos));
                    $codigo_nie = trim($response->codigo_nie);
                    $nombre_modalidad = mb_convert_encoding(trim($response->nombre_modalidad), 'ISO-8859-1', 'UTF-8');
                    $nombre_grado = mb_convert_encoding(trim($response->nombre_grado), 'ISO-8859-1', 'UTF-8');
                    $nombre_seccion = mb_convert_encoding(trim($response->nombre_seccion), 'ISO-8859-1', 'UTF-8');
                    $nombre_turno = mb_convert_encoding(trim($response->nombre_turno), 'ISO-8859-1', 'UTF-8');
                    $nombre_annlectivo = mb_convert_encoding(trim($response->nombre_annlectivo), 'ISO-8859-1', 'UTF-8');
                    $nombre_foto = trim($response->foto);
                    $codigo_genero = trim($response->codigo_genero);
                    $correo_estudiante = trim($response->correo_estudiante);

                    if (file_exists($logo_uno_path)) {
                        $fpdf->Image($logo_uno_path, 10, 10, 20, 25);
                    }
                    $fpdf->Cell(40, $alto_cell[0], "CENTRO ESCOLAR:", 1, 0, 'L');
                    $fpdf->Cell(135, $alto_cell[0], $codigo_institucion_infra . " - " . $nombre_institucion, 1, 1, 'L');
                    $fpdf->SetX(30);
                    $fpdf->Cell(40, $alto_cell[0], "Estudiante", 1, 0, 'L');
                    $fpdf->Cell(135, $alto_cell[0], $codigo_nie . " - " . $nombre_completo, 1, 1, 'L');
                    $fpdf->SetX(30);
                    $fpdf->Cell(40, $alto_cell[0], mb_convert_encoding("Correo Electrónico", "ISO-8859-1", "UTF-8"), 1, 0, 'L');
                    $fpdf->Cell(135, $alto_cell[0], $correo_estudiante, 1, 1, 'L');
                    $fpdf->SetX(30);
                    $fpdf->Cell(40, $alto_cell[0], mb_convert_encoding("Nivel", "ISO-8859-1", "UTF-8"), 1, 0, 'L');
                    $fpdf->Cell(115, $alto_cell[0], $nombre_modalidad, 1, 1, 'L');
                    $fpdf->SetX(30);
                    $fpdf->Cell(15, $alto_cell[0], "Grado", 1, 0, 'L');
                    $fpdf->Cell(70, $alto_cell[0], $nombre_grado, 1, 0, 'L');
                    $fpdf->Cell(15, $alto_cell[0], mb_convert_encoding("Sección", "ISO-8859-1", "UTF-8"), 1, 0, 'L');
                    $fpdf->Cell(10, $alto_cell[0], $nombre_seccion, 1, 0, 'C');
                    $fpdf->Cell(20, $alto_cell[0], "Turno", 1, 0, 'L');
                    $fpdf->Cell(30, $alto_cell[0], $nombre_turno, 1, 0, 'C');
                    $fpdf->Cell(22, $alto_cell[0], mb_convert_encoding("Año Lectivo", "ISO-8859-1", "UTF-8"), 1, 0, 'L');
                    $fpdf->Cell(10, $alto_cell[0], mb_convert_encoding($nombre_annlectivo, "ISO-8859-1", "UTF-8"), 1, 1, 'C');

                    $foto_path_abs = public_path('img/fotos/' . $codigo_institucion_infra . '/' . $nombre_foto);
                    if (file_exists($foto_path_abs) && !empty($nombre_foto)) {
                        $fpdf->Image($foto_path_abs, 240, 5, 35, 40);
                    } else {
                        $avatar = ($codigo_genero == '01') ? 'avatar_masculino.png' : 'avatar_femenino.png';
                        $avatar_path = public_path('img/' . $avatar);
                        if (file_exists($avatar_path)) {
                            $fpdf->Image($avatar_path, 240, 5, 35, 40);
                        }
                    }

                    $fpdf->SetX(30);
                    $fpdf->SetFont('Arial', 'B', '7');
                    $fpdf->Cell(30, $alto_cell[0], "A1->Actividad 1 (35%)", 'LR', 0, 'L');
                    $fpdf->Cell(30, $alto_cell[0], "A2->Actividad 2 (35%)", 'LR', 0, 'L');
                    $fpdf->Cell(35, $alto_cell[0], "PO->Prueba Objetiva (30%)", 'LR', 0, 'L');
                    $fpdf->Cell(35, $alto_cell[0], "PP->Promedio Periodo", 'LR', 0, 'L');
                    $fpdf->Cell(30, $alto_cell[0], "PF->Promedio Final", 'LR', 1, 'L');
                    $fpdf->SetX(30);
                    $fpdf->Cell(35, $alto_cell[0], mb_convert_encoding("NR1->Nota Recuperación 1", 'ISO-8859-1', 'UTF-8'), 'LR', 0, 'L');
                    $fpdf->Cell(35, $alto_cell[0], mb_convert_encoding("NR2->Nota Recuperación 2", 'ISO-8859-1', 'UTF-8'), 'LR', 0, 'L');
                    $fpdf->Cell(20, $alto_cell[0], "A->Aprobado", 'LR', 0, 'L');
                    $fpdf->Cell(20, $alto_cell[0], "R->Reprobado", 'LR', 0, 'L');
                    $fpdf->Cell(20, $alto_cell[0], "NF->Nota Final", 'LR', 1, 'L');

                    if ($codigo_modalidad >= '03' && $codigo_modalidad <= '05') {
                        $valor_periodo = 2;
                        $valor_actividades = 15;
                        $ancho_area_asignatura = 180;
                    } elseif (($codigo_modalidad >= '06' && $codigo_modalidad <= '09') || $codigo_modalidad == '15' || $codigo_modalidad == '21' || $codigo_modalidad == '17') {
                        $valor_periodo = 3;
                        $valor_actividades = 20;
                        $ancho_area_asignatura = 210;
                    } elseif ($codigo_modalidad >= '10' && $codigo_modalidad <= '12') {
                        $valor_periodo = 4;
                        $valor_actividades = 25;
                        $ancho_area_asignatura = 240;
                    } else {
                        $valor_periodo = 2;
                        $valor_actividades = 15;
                        $ancho_area_asignatura = 186;
                    }

                    $periodos_a = ['PERIODO 1', 'PERIODO 2', 'PERIODO 3', 'PERIODO 4', 'PERIODO 5', 'PROMEDIO FINAL', 'R'];
                    $actividad_periodo = ['A1', 'A2', 'PO', 'R', 'PP', 'PF'];

                    $fpdf->Cell($ancho_cell[0], $alto_cell[0], "", 'LRT', 0, 'L');
                    for ($pp = 0; $pp <= $valor_periodo; $pp++) {
                        $border = ($pp == $valor_periodo) ? 1 : 'LRTB';
                        $newLine = ($pp == $valor_periodo) ? 1 : 0;
                        $fpdf->Cell($ancho_cell[2], $alto_cell[0], $periodos_a[$pp], $border, $newLine, 'C');
                    }

                    $fpdf->Cell($ancho_cell[0], $alto_cell[0], "Componente del Plan de Estudio", 'LRB', 0, 'C');
                    for ($pp = 0; $pp <= $valor_periodo; $pp++) {
                        for ($ap = 0; $ap < count($actividad_periodo) - 1; $ap++) {
                            $fpdf->Cell($ancho_cell[1], $alto_cell[0], $actividad_periodo[$ap], 1, 0, 'C');
                        }
                        if ($pp == $valor_periodo) {
                            $fpdf->Cell($ancho_cell[1], $alto_cell[0], $actividad_periodo[5], 1, 0, 'C');
                        }
                    }

                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], 'NR1', 1, 0, 'C');
                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], 'NR2', 1, 0, 'C');
                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], 'NF', 1, 0, 'C');
                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], $periodos_a[6], 1, 1, 'C');
                }

                $codigo_asignatura = trim($response->codigo_asignatura);
                $codigo_area = trim($response->codigo_area);
                $nota_actividades_0 = [
                    null,
                    $response->nota_a1_1, $response->nota_a2_1, $response->nota_a3_1, $response->nota_r_1, $response->nota_p_p_1,
                    $response->nota_a1_2, $response->nota_a2_2, $response->nota_a3_2, $response->nota_r_2, $response->nota_p_p_2,
                    $response->nota_a1_3, $response->nota_a2_3, $response->nota_a3_3, $response->nota_r_3, $response->nota_p_p_3,
                    $response->nota_a1_4, $response->nota_a2_4, $response->nota_a3_4, $response->nota_r_4, $response->nota_p_p_4,
                    $response->nota_a1_5, $response->nota_a2_5, $response->nota_a3_5, $response->nota_r_5, $response->nota_p_p_5,
                    $response->recuperacion, $response->nota_recuperacion_2, $response->nota_final
                ];

                $fpdf->SetFillColor(200, 200, 200);
                $fpdf->SetTextColor(0);
                $fpdf->SetFont('Times', 'B', 12);

                if ($codigo_area == '01' && $catalogo_area_basica) {
                    $fpdf->Cell($ancho_area_asignatura, 6, strtoupper(mb_convert_encoding($catalogo_area_asignatura_area[0], "ISO-8859-1", "UTF-8")), 1, 1, 'L', true);
                    $catalogo_area_basica = false;
                }
                if ($codigo_area == '02' && $catalogo_area_formativa) {
                    $fpdf->Cell($ancho_area_asignatura, 6, strtoupper(mb_convert_encoding($catalogo_area_asignatura_area[1], "ISO-8859-1", "UTF-8")), 1, 1, 'L', true);
                    $catalogo_area_formativa = false;
                }
                if ($codigo_area == '03' && $catalogo_area_tecnica) {
                    $fpdf->Cell($ancho_area_asignatura, 6, strtoupper(mb_convert_encoding($catalogo_area_asignatura_area[2], "ISO-8859-1", "UTF-8")), 1, 1, 'L', true);
                    $catalogo_area_tecnica = false;
                }
                if ($codigo_area == '07' && $catalogo_area_cc) {
                    $fpdf->Cell($ancho_area_asignatura, 6, strtoupper(mb_convert_encoding($catalogo_area_asignatura_area[6], "ISO-8859-1", "UTF-8")), 1, 1, 'L', true);
                    $catalogo_area_cc = false;
                }
                if ($codigo_area == '08' && $catalogo_area_complementaria) {
                    $fpdf->Cell($ancho_area_asignatura, 6, strtoupper(mb_convert_encoding($catalogo_area_asignatura_area[7], "ISO-8859-1", "UTF-8")), 1, 1, 'L', true);
                    $catalogo_area_complementaria = false;
                }

                $fpdf->SetFont('Arial', '', '7');
                $buscar = array_search($codigo_asignatura, $datos_asignatura['codigo']);
                $NombreAsignatura = ($buscar !== false) ? $datos_asignatura['nombre'][$buscar] : 'Asignatura Desconocida';

                if ($codigo_area == "03" && $codigo_modalidad == "15") {
                    $NumeroAnchoColumna = 4;
                    $NombreStringAncho = 165;
                } else {
                    $NumeroAnchoColumna = 0;
                    $NombreStringAncho = 60;
                }
                $fpdf->Cell($ancho_cell[$NumeroAnchoColumna], $alto_cell[0], $codigo_asignatura . "-" . substr($NombreAsignatura, 0, $NombreStringAncho), 1, 0, 'L');

                if (!($codigo_area == "03" && $codigo_modalidad == "15")) {
                    for ($na = 1; $na <= $valor_actividades; $na++) {
                        $isPromedioPeriodo = ($na % 5 === 0);
                        $notaActual = $nota_actividades_0[$na];
                        $celdaNota = ($notaActual == 0 && $notaActual !== null && $notaActual !== '0.0') ? '' : $notaActual;

                        if ($isPromedioPeriodo) {
                            $fpdf->SetFillColor(218, 215, 215);
                            $fpdf->SetFont('Arial', 'B', '7');
                        } else {
                            $fpdf->SetFillColor(255, 255, 255);
                            $fpdf->SetFont('Arial', '', '7');
                        }

                        if ($codigo_area == '07' && $isPromedioPeriodo && $celdaNota !== '') {
                            $celdaNota = resultado_concepto($codigo_modalidad, $celdaNota);
                            $fpdf->Cell($ancho_cell[1], $alto_cell[0], $celdaNota, 1, 0, 'C', true);
                        } elseif ($codigo_area == '07' && !$isPromedioPeriodo) {
                            $fpdf->Cell($ancho_cell[1], $alto_cell[0], '', 'TB', 0, 'C', true);
                        } else {
                            $fpdf->Cell($ancho_cell[1], $alto_cell[0], $celdaNota, 1, 0, 'C', true);
                        }
                    }
                }

                $fpdf->SetFont('Arial', 'B', '7');
                $fpdf->SetFillColor(255, 255, 255);

                $pf_mostrar = ($nota_actividades_0[28] == 0 && $nota_actividades_0[28] !== null) ? '' : $nota_actividades_0[28];
                $fpdf->Cell($ancho_cell[1], $alto_cell[0], $pf_mostrar, 1, 0, 'C');

                $nr1_mostrar = ($nota_actividades_0[26] == 0 && $nota_actividades_0[26] !== null) ? '' : $nota_actividades_0[26];
                $fpdf->Cell($ancho_cell[1], $alto_cell[0], $nr1_mostrar, 1, 0, 'C');

                $nr2_mostrar = ($nota_actividades_0[27] == 0 && $nota_actividades_0[27] !== null) ? '' : $nota_actividades_0[27];
                $fpdf->Cell($ancho_cell[1], $alto_cell[0], $nr2_mostrar, 1, 0, 'C');

                if ($pf_mostrar === '') {
                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], '', 1, 0, 'C');
                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], '', 1, 1, 'C');
                } else {
                    $result = resultado_final($codigo_modalidad, $nota_actividades_0[26], $nota_actividades_0[27], $nota_actividades_0[28], $codigo_area);
                    $nf_final = round($result[1], 0);
                    $resultado_letra = $result[0];

                    $fpdf->SetTextColor($resultado_letra == "R" ? 255 : 0, 0, 0);
                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], $nf_final, 1, 0, 'C');
                    $fpdf->Cell($ancho_cell[1], $alto_cell[0], $resultado_letra, 1, 1, 'C');
                    $fpdf->SetTextColor(0);
                }
                $fila++;
            }

            $ultima_linea = $fpdf->GetY();
            if ($ultima_linea > 170) {
                $fpdf->AddPage();
                $ultima_linea = 10;
            }

            $fpdf->SetY($ultima_linea + 20);
            $fpdf->SetFont('Arial', '', 9);
            $fpdf->SetX(40);
            $fpdf->Cell($ancho_cell[1], $alto_cell[0], $nombre_director, 0, 0, 'C');
            $fpdf->Cell(120, $alto_cell[0], '', 0, 0, 'C');
            $fpdf->Cell($ancho_cell[1], $alto_cell[0], $nombre_personal, 0, 1, 'C');
            $fpdf->SetX(40);
            $fpdf->Cell($ancho_cell[1], $alto_cell[0], 'Director', 0, 0, 'C');
            $fpdf->Cell(120, $alto_cell[0], '', 0, 0, 'C');
            $fpdf->Cell($ancho_cell[1], $alto_cell[0], 'Docente responsable', 0, 1, 'C');

            if (!empty($firma_docente)) {
                $firma_docente_path_abs = public_path('img/firmas/' . $codigo_institucion_infra . '/' . $firma_docente);
                if (file_exists($firma_docente_path_abs)) {
                    $fpdf->Image($firma_docente_path_abs, $fpdf->GetX() + 130, $fpdf->GetY() - 25, 20, 30);
                }
            }
            if (file_exists($firma_director_path)) {
                $fpdf->Image($firma_director_path, 30, $ultima_linea + 5, 20, 15);
            }
            if (file_exists($sello_direccion_path)) {
                $fpdf->Image($sello_direccion_path, 60, $ultima_linea + 5, 25, 25);
            }

            $nombre_archivo_personalizado = "{$nombre_completo} - {$codigo_nie}.pdf";

            if ($accion == 'string') {
                return $fpdf->Output('S');
            }

            $modo_salida = ($accion == 'descargar') ? 'D' : 'I';
            return $fpdf->Output($modo_salida, $nombre_archivo_personalizado);
        } catch (\Exception $e) {
            Log::error('Error al generar PDF (FPDF): ' . $e->getMessage() . ' en línea ' . $e->getLine() . ' Archivo: ' . $e->getFile());
            $fpdfError = new Fpdf('P', 'mm', 'Letter');
            $fpdfError->AddPage();
            $fpdfError->SetFont('Arial', 'B', 12);
            $fpdfError->Cell(0, 10, 'Error al generar la boleta', 0, 1, 'C');
            $fpdfError->SetFont('Arial', '', 10);
            $fpdfError->MultiCell(0, 5, 'Se produjo un error al procesar su solicitud. Por favor, contacte al administrador.');
            $fpdf->MultiCell(0, 5, 'Error: ' . mb_convert_encoding($e->getMessage(), 'ISO-8859-1', 'UTF-8'));
            return $fpdfError->Output('S');
        }
    }
}