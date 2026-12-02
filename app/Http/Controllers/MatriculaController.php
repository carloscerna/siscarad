<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
//
use App\Models\Tablas\Annlectivo;
use App\Models\Tablas\Calificaciones;
use App\Models\Tablas\CatalogoFamiliar;
use App\Models\Tablas\EstudianteMatricula;
use App\Models\Estudiante;

use Illuminate\Support\Facades\DB;

class MatriculaController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        // vERIFICAR EL AÑO LECTIVO ACTIVO
        $annlectivo=Annlectivo::where('estatus', true)->orderBy('codigo', 'asc')->pluck('nombre','codigo')->toarray();
        // vERIFICAR EL AÑO LECTIVO ACTIVO
        $codigo_familiar_0=CatalogoFamiliar::all()->pluck('descripcion','codigo')->toarray();
        // return view
        return view('matricula.index', compact('annlectivo','codigo_familiar_0'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }
    /*
    public function getGradoSeccionMatricula()
    {
        $codigo_personal = $_POST['id'];
        $codigo_annlectivo = $_POST['codigo_annlectivo'];
        $GradoSeccionTurno = array();

            $CargaDocente = DB::table('encargado_grado')
                ->distinct()
                ->join('bachillerato_ciclo','encargado_grado.codigo_bachillerato','=','bachillerato_ciclo.codigo')
                ->join('grado_ano','encargado_grado.codigo_grado','=','grado_ano.codigo')
                ->join('seccion', 'encargado_grado.codigo_seccion', '=', 'seccion.codigo')                
                ->join('turno','encargado_grado.codigo_turno', '=', 'turno.codigo')
                ->select('codigo_bachillerato', 'codigo_grado','codigo_seccion', 'codigo_turno', 'codigo_docente','bachillerato_ciclo.nombre as nombre_bachillerato', 'grado_ano.nombre as nombre_grado'
                ,'seccion.nombre as nombre_seccion', 'turno.nombre as nombre_turno')
                ->where('codigo_docente', '=', $codigo_personal)
                ->where([
                    ['codigo_docente', '=', $codigo_personal],
                    ['codigo_ann_lectivo', '=', $codigo_annlectivo],
                    ['encargado', '=', 'true'],
                    ])
                ->get();
                
                $fila_array = 0;
                foreach($CargaDocente as $response){  //Llenar el arreglo con datos
                    $codigos_ = $response->codigo_grado . $response->codigo_seccion . $response->codigo_turno . $response->codigo_bachillerato; 
                    $nombres_ = trim($response->nombre_grado) . ' ' . trim($response->nombre_seccion) . ' - ' . trim($response->nombre_turno) . ' - ' . trim($response->nombre_bachillerato);
                    $GradoSeccionTurno[$fila_array] = array ( 
                        "codigo_gradoseccionturno" => $codigos_,
                        "nombre_gradoseccionturno" => $nombres_,
                    ); 
                    $fila_array++;
                }

            // 1. Consultar la información del año lectivo para extraer sus fechas de matrícula
            $annLectivo = Annlectivo::where('codigo', $codigo_annlectivo)->first();

            // 2. Retornar un objeto JSON estructurado con los grados y los datos del año lectivo
            return response()->json([
                'grados' => $GradoSeccionTurno,
                'ann_lectivo' => $annLectivo
            ]);
    }*/
public function getGradoSeccionMatricula(Request $request)
{
    $codigo_personal = $request->input('id');
    $codigo_annlectivo = $request->input('codigo_annlectivo');
    $user = auth()->user();
    $esGlobal = $user && ($user->hasRole('Super Admin') || $user->hasRole('Administrador'));

    $query = DB::table('encargado_grado')
        ->distinct()
        ->join('bachillerato_ciclo', 'encargado_grado.codigo_bachillerato', '=', 'bachillerato_ciclo.codigo')
        ->join('grado_ano', 'encargado_grado.codigo_grado', '=', 'grado_ano.codigo')
        ->join('seccion', 'encargado_grado.codigo_seccion', '=', 'seccion.codigo')
        ->join('turno', 'encargado_grado.codigo_turno', '=', 'turno.codigo')
        ->select(
            'codigo_bachillerato',
            'codigo_grado',
            'codigo_seccion',
            'codigo_turno',
            'bachillerato_ciclo.nombre as nombre_bachillerato',
            'grado_ano.nombre as nombre_grado',
            'seccion.nombre as nombre_seccion',
            'turno.nombre as nombre_turno'
        )
        ->where('codigo_ann_lectivo', '=', $codigo_annlectivo);

    // Si NO es usuario global, filtrar estrictamente por el docente logueado
    if (!$esGlobal) {
        $query->where('codigo_docente', '=', $codigo_personal)
              ->where('encargado', '=', 'true');
    }

    $CargaDocente = $query->orderBy('codigo_grado', 'asc')
                          ->orderBy('codigo_seccion', 'asc')
                          ->get();

    $GradoSeccionTurno = [];
    foreach ($CargaDocente as $response) {
        $codigos_ = $response->codigo_grado . $response->codigo_seccion . $response->codigo_turno . $response->codigo_bachillerato;
        $nombres_ = trim($response->nombre_grado) . ' ' . trim($response->nombre_seccion) . ' - ' . trim($response->nombre_turno) . ' - ' . trim($response->nombre_bachillerato);
        
        $GradoSeccionTurno[] = [
            "codigo_gradoseccionturno" => $codigos_,
            "nombre_gradoseccionturno" => $nombres_,
        ];
    }

    $annLectivo = Annlectivo::where('codigo', $codigo_annlectivo)->first();

    return response()->json([
        'grados' => $GradoSeccionTurno,
        'ann_lectivo' => $annLectivo
    ]);
}


    // NOMINA DE ESTUDIANTES.
    public function getGradoSeccionMatriculaTodos()
    {
        $codigo_annlectivo = $_POST['codigo_annlectivo'];
        $codigo_institucion = $_POST['codigo_institucion'];
        $codigo_gradoseccionturno = $_POST['codigo_gradoseccionturno'];
        $codigo_grado = substr($codigo_gradoseccionturno,0,2);
        $codigo_seccion = substr($codigo_gradoseccionturno,2,2);
        $codigo_turno = substr($codigo_gradoseccionturno,4,2);
        $codigo_modalidad = substr($codigo_gradoseccionturno,6,2);

         // Cabecera - INFORMACION GENERAL DE LA INSTITUCION
         $EstudianteInformacionInstitucion = DB::table('informacion_institucion as inf')
         ->leftjoin('personal as p','p.codigo_cargo','=','inf.nombre_director')
         ->select('inf.id_institucion','inf.codigo_institucion','inf.nombre_institucion','inf.telefono_uno','inf.logo_uno','inf.direccion_institucion','inf.nombre_director',
                     'inf.logo_dos','inf.logo_tres',
                 DB::raw("TRIM(CONCAT(BTRIM(p.nombres), CAST(' ' AS VARCHAR), BTRIM(p.apellidos))) as full_name"),
                 )
         ->where([
             ['id_institucion', '=', $codigo_institucion],
             ])
         ->orderBy('id_institucion','asc')
         ->limit(1)
         ->get();
         // extgraer datos para el encabezado
         $alto_cell = array('5'); $ancho_cell = array('60','6','24','30');
         foreach($EstudianteInformacionInstitucion as $response_i){  //Llenar el arreglo con datos
             $nombre_institucion = utf8_decode(trim($response_i->nombre_institucion));
             $nombre_director = utf8_decode(trim($response_i->full_name));
             $codigo_institucion = utf8_decode(trim($response_i->codigo_institucion));
             $logo_uno = "/img/".utf8_decode(trim($response_i->logo_uno));
             $firma_director = "/img/".utf8_decode(trim($response_i->logo_dos));
             $sello_direccion = "/img/".utf8_decode(trim($response_i->logo_tres));
             // LOGO DE LA INSTITUCIÓN
         //        $this->fpdf->image(URL::to($logo_uno),10,5,15,20);
           //      $this->fpdf->Cell(40, $alto_cell[0],"CENTRO ESCOLAR:",1,0,'L');       
             //    $this->fpdf->Cell(135, $alto_cell[0],$codigo_institucion . " - " .$nombre_institucion,1,1,'L');       
         } // FIN DEL FOREACH para los datos de la insitucion.

        $EstudiantesPresentes = DB::table('alumno as a')
                ->join('alumno_matricula as am','a.id_alumno','=','am.codigo_alumno')
                ->select('a.id_alumno as codigo_alumno','a.codigo_nie','a.codigo_genero','a.foto','a.ruta_pn', 'a.edad',
                        'am.retirado','am.sobreedad','am.repitente', 'am.codigo_resultado',
                        DB::raw("TRIM(CONCAT(BTRIM(a.apellido_paterno), CAST(' ' AS VARCHAR), BTRIM(a.apellido_materno), CAST(' ' AS VARCHAR), BTRIM(a.nombre_completo))) as full_name"))
                ->where([
                    ['am.codigo_bach_o_ciclo', '=', $codigo_modalidad],
                    ['am.codigo_ann_lectivo', '=', $codigo_annlectivo],
                    ['am.codigo_grado', '=', $codigo_grado],
                    ['am.codigo_seccion', '=', $codigo_seccion],
                    ['am.codigo_turno', '=', $codigo_turno],
                    ])
                ->orderBy('full_name','asc')
                ->get();
                // array
                $Presentes = array(); $contenido = "";
                $fila_array = 0; $total_ = 0;
                foreach($EstudiantesPresentes as $response){  //Llenar el arreglo con datos
                    $retiradoss_ = trim($response->retirado);
                    $repitentess_ = trim($response->repitente);
                    $sobreedads_ = trim($response->sobreedad);
                    $codigo_genero_ = trim($response->codigo_genero); //01- masculino ; 02-Femenino
                    $full_name = trim($response->full_name);
                    $codigo_nie = trim($response->codigo_nie);
                    $codigo_alumno = $response->codigo_alumno;
                    $nombre_foto = trim($response->foto);
                    $foto = trim($response->foto);
                    $ruta_pn = trim($response->ruta_pn);
                    $codigo_genero = trim($response->codigo_genero);
                    $edad = trim($response->edad);
                    $sobreedad = trim($response->sobreedad);
                    $retirado = trim($response->retirado);
                    $codigo_resultado = trim($response->codigo_resultado);


// AQUÍ ES DONDE DEBES COLOCAR LA CONDICIÓN:
    // Permitir matrícula activa si es Parvularia, Primer Grado o si está Promovido (resultado == "3")
    if ($codigo_grado == '4P' || 
        $codigo_grado == '5P' || 
        $codigo_grado == '6P' || 
        $codigo_grado == '01')
        {
        $codigo_resultado = "3";
                $matricula = true;
        

    } else {
        $matricula = false;
    }


                        // FOTO DEL ESTUDIANTE.
                        if (file_exists('c:/wamp64/www/registro_academico/img/fotos/'.$codigo_institucion.'/'.$nombre_foto))
                        {
                            //$img = 'c:/wamp64/www/registro_academico/img/fotos/'.$codigo_institucion.'/'.$nombre_foto;	
                            $img = '/siscarad/public/img/fotos/'.$codigo_institucion.'/'.$nombre_foto;	
                            //$this->fpdf->image($img,180,5,25,30);
                        }else if($codigo_genero == '01'){
                                $fotos = 'avatar_masculino.png';
                                $img = '/siscarad/public/img/'.$fotos;
                                //$this->fpdf->image(URL::to($img),180,5,25,30);
                            }
                            else{
                                $fotos = 'avatar_femenino.png';
                                $img = '/siscarad/public/img/'.$fotos;
                                //$this->fpdf->image(URL::to($img),180,5,25,30);
                            }
                        //
                    // calculo de presentes.
                        $Presentes[$fila_array] = array ( 
                            "total_estudiantes" => $total_,
                            "apellidos_nombres_estudiantes" => $full_name,
                            "codigo_nie" => $codigo_nie,
                            "codigo_alumno" => $codigo_alumno,
                            "foto" => $img,
                            "nombre_foto" => $foto,
                            "codigo_institucion" => $codigo_institucion,
                            "ruta_pn" => $ruta_pn,
                            "edad"=> $edad,
                            "retirado"=>$retirado,
                            "sobreedad"=>$sobreedad,
                            "codigo_resultado"=>$codigo_resultado,
                            "codigo_grado"=>$codigo_grado
                        ); 
                    // total estudiantes
                    $total_++;
                    $fila_array++;
                };
           return $Presentes;
    }

 public function getDatosResponsables()
    {
        $codigo_alumno = $_POST['id'];
        $codigo_modalidad = $_POST['codigo_modalidad'];
        $codigo_grado = $_POST['codigo_grado'];
        $codigo_annlectivo = $_POST['codigo_annlectivo'];

        // 1. VERIFICAR SI EXISTE CARGA ACADÉMICA PARA EL GRADO Y AÑO DE DESTINO
        $cargaAcademicaCount = DB::table('a_a_a_bach_o_ciclo')
            ->where('codigo_bach_o_ciclo', '=', $codigo_modalidad)
            ->where('codigo_grado', '=', $codigo_grado)
            ->where('codigo_ann_lectivo', '=', $codigo_annlectivo)
            ->count();

        $tiene_carga_academica = ($cargaAcademicaCount > 0);

        $DatosResponsables = array();

        // Traer datos del Estudiante
        $EstudianteDatos = Estudiante::where('id_alumno', '=', $codigo_alumno)->get();
        $nombre = ""; $apellido_materno = ""; $apellido_paterno = ""; $telefono_celular = ""; $posee_hermano = "";
        
        foreach($EstudianteDatos as $response){
            $nombre = trim($response->nombre_completo);
            $apellido_materno = trim($response->apellido_materno);
            $apellido_paterno = trim($response->apellido_paterno);
            $telefono_celular = trim($response->telefono_celular);
            $posee_hermano = trim($response->posee_hermano);
        }

        // Verificar si ya existe la matrícula
        $estado_matricular = "no";
        $EstudianteMatriculaCount = EstudianteMatricula::where('codigo_alumno', '=', $codigo_alumno)
            ->where('codigo_bach_o_ciclo',"=",$codigo_modalidad)
            ->where('codigo_grado','=',$codigo_grado)
            ->where('codigo_ann_lectivo','=',$codigo_annlectivo)
            ->count();

        if($EstudianteMatriculaCount != 0){
            $estado_matricular = "si";
        }

        // Consultar la descripción o nombre real de la modalidad en bachillerato_ciclo
        $bachilleratoInfo = DB::table('bachillerato_ciclo')
            ->where('codigo', '=', $codigo_modalidad)
            ->first();

        $nombreModalidadReal = $bachilleratoInfo ? trim($bachilleratoInfo->nombre) : 'Modalidad General';


        $DatosResponsablesEstudiantes = DB::table('alumno_encargado')
            ->select('id_alumno_encargado', 'nombres','telefono', 'direccion', 'encargado','codigo_familiar', 'dui')
            ->where('codigo_alumno', '=', $codigo_alumno)
            ->orderBy('id_alumno_encargado','asc')
            ->get();
            
        $fila_array = 0;
        foreach($DatosResponsablesEstudiantes as $response){
            $id_encargado_ = $response->id_alumno_encargado; 
            $nombres = trim($response->nombres); 
            $telefono = trim($response->telefono); 
            $direccion = trim($response->direccion); 
            $encargado  = $response->encargado; 
            $codigo_familiar = $response->codigo_familiar; 
            $dui = $response->dui;

            $DatosResponsables[$fila_array] = array ( 
                "id_" => $id_encargado_,
                "nombres"=>$nombres,
                "telefono"=>$telefono,
                "direccion"=>$direccion,
                "encargado"=>$encargado,
                "codigo_familiar"=>$codigo_familiar,
                "dui"=>$dui,
                "fila"=>$fila_array,
                "estado_matricular"=> $estado_matricular,
                "nombreEstudiante"=> $nombre." ".$apellido_paterno." ".$apellido_materno,
                "numeroCelular"=>$telefono_celular,
                "poseeHermano"=>$posee_hermano
            ); 
            $fila_array++;
        }

        // Retornar respuesta estructurada con la validación de carga académica
        return response()->json([
            'responsables' => $DatosResponsables,
            'tiene_carga_academica' => $tiene_carga_academica,
            'nombre_modalidad' => $nombreModalidadReal
        ]);
    }

   
    public function getDatosMatriculaGuardar(Request $request)
{
    $codigo_alumno = trim($request->input('codigo_alumno'));
    $codigo_modalidad = trim($request->input('codigo_modalidad'));
    $codigo_grado = trim($request->input('codigo_grado'));
    $codigo_seccion = trim($request->input('codigo_seccion'));
    $codigo_turno = trim($request->input('codigo_turno'));
    $codigo_annlectivo = trim($request->input('codigo_annlectivo'));

    $codigo_id = $request->input('codigo_id', []);
    $codigo_familiar = $request->input('codigo_familiar', []);
    $telefono = $request->input('telefono', []);
    $nombre_encargado_otro = $request->input('nombreotro');
    $direccion = $request->input('direccion');
    $numeroEstudiante = $request->input('telefonoEstudiante');
    $BooleanHermano = $request->input('otroHermano');
    $Encargado = $request->input('encargado', []);

    try {
        return DB::transaction(function () use (
            $codigo_alumno, $codigo_modalidad, $codigo_grado, $codigo_seccion,
            $codigo_turno, $codigo_annlectivo, $codigo_id, $codigo_familiar,
            $telefono, $nombre_encargado_otro, $direccion, $numeroEstudiante,
            $BooleanHermano, $Encargado
        ) {
            // 1. Verificar si ya existe la matrícula
            $matriculaExistente = DB::table('alumno_matricula')
                ->where('codigo_alumno', $codigo_alumno)
                ->whereRaw('TRIM(codigo_bach_o_ciclo) = ?', [$codigo_modalidad])
                ->whereRaw('TRIM(codigo_grado) = ?', [$codigo_grado])
                ->whereRaw('TRIM(codigo_ann_lectivo) = ?', [$codigo_annlectivo])
                ->first();

            if ($matriculaExistente) {
                $id_matricula = $matriculaExistente->id_alumno_matricula;
                $mensaje_matricula = "El estudiante ya poseía registro en alumno_matricula (ID: $id_matricula).";
            } else {
                // Insertar directamente con todos los campos y recuperar el ID real
                $id_matricula = DB::table('alumno_matricula')->insertGetId([
                    'codigo_alumno'       => $codigo_alumno,
                    'codigo_bach_o_ciclo' => $codigo_modalidad,
                    'codigo_grado'        => $codigo_grado,
                    'codigo_seccion'      => $codigo_seccion,
                    'codigo_turno'        => $codigo_turno,
                    'codigo_ann_lectivo'  => $codigo_annlectivo,
                ], 'id_alumno_matricula');

                $mensaje_matricula = "Matrícula creada exitosamente (ID: $id_matricula).";
            }

            // 2. Verificar si ya tiene asignaturas en la tabla 'nota'
            $notasCount = DB::table('nota')
                ->where('codigo_alumno', $codigo_alumno)
                ->where('codigo_matricula', $id_matricula)
                ->count();

            $asignaturasInsertadas = 0;

            if ($notasCount == 0) {
                // Consultar asignaturas usando TRIM para evitar problemas con campos CHAR en PostgreSQL
                $consultaIdAA = DB::table('a_a_a_bach_o_ciclo')
                    ->select('codigo_asignatura', 'orden')
                    ->whereRaw('TRIM(codigo_bach_o_ciclo) = ?', [$codigo_modalidad])
                    ->whereRaw('TRIM(codigo_grado) = ?', [$codigo_grado])
                    ->whereRaw('TRIM(codigo_ann_lectivo) = ?', [$codigo_annlectivo])
                    ->orderBy('orden', 'asc')
                    ->get();

                if ($consultaIdAA->isEmpty()) {
                    return response()->json([
                        'status' => 'warning',
                        'matricula_guardada' => true,
                        'notas_guardadas' => false,
                        'id_alumno_matricula' => $id_matricula,
                        'mensaje' => "Se guardó la matrícula, pero NO se encontraron asignaturas en a_a_a_bach_o_ciclo para Modalidad: $codigo_modalidad, Grado: $codigo_grado, Año: $codigo_annlectivo."
                    ]);
                }

                foreach ($consultaIdAA as $asignatura) {
                    DB::table('nota')->insert([
                        'codigo_alumno'     => $codigo_alumno,
                        'codigo_matricula'  => $id_matricula,
                        'codigo_asignatura' => trim($asignatura->codigo_asignatura),
                        'orden'             => $asignatura->orden
                    ]);
                    $asignaturasInsertadas++;
                }
            }

            // 3. Actualizar responsables y datos del estudiante
            for ($i = 0; $i < count($codigo_id); $i++) {
                if (!empty($codigo_id[$i])) {
                    $tel = isset($telefono[$i]) ? trim($telefono[$i]) : '';
                    if ($i == 2) {
                        DB::update("UPDATE alumno_encargado SET codigo_familiar = ?, telefono = ?, nombres = ?, direccion = ?, encargado = ? WHERE id_alumno_encargado = ?", [
                            $codigo_familiar[$i], $tel, $nombre_encargado_otro, $direccion, $Encargado[$i], $codigo_id[$i]
                        ]);
                    } else {
                        DB::update("UPDATE alumno_encargado SET codigo_familiar = ?, telefono = ?, direccion = ?, encargado = ? WHERE id_alumno_encargado = ?", [
                            $codigo_familiar[$i], $tel, $direccion, $Encargado[$i], $codigo_id[$i]
                        ]);
                    }
                }
            }

            DB::update("UPDATE alumno SET direccion_alumno = ?, telefono_celular = ?, posee_hermano = ? WHERE id_alumno = ?", [
                $direccion, $numeroEstudiante, $BooleanHermano, $codigo_alumno
            ]);

            return response()->json([
                'status' => 'success',
                'matricula_guardada' => true,
                'notas_guardadas' => true,
                'id_alumno_matricula' => $id_matricula,
                'asignaturas_count' => $asignaturasInsertadas > 0 ? $asignaturasInsertadas : $notasCount,
                'mensaje' => "$mensaje_matricula Asignaturas registradas en nota: " . ($asignaturasInsertadas > 0 ? $asignaturasInsertadas : $notasCount)
            ]);
        });
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'mensaje' => 'Error SQL: ' . $e->getMessage()
        ], 500);
    }
}

public function verificarDobleMatricula(Request $request)
{
    $codigo_alumno = trim($request->input('codigo_alumno'));
    $codigo_modalidad = trim($request->input('codigo_modalidad'));
    $codigo_grado = trim($request->input('codigo_grado'));
    $codigo_annlectivo = trim($request->input('codigo_annlectivo'));

    // 1. Verificar en alumno_matricula
    $matricula = DB::table('alumno_matricula')
        ->where('codigo_alumno', $codigo_alumno)
        ->whereRaw('TRIM(codigo_bach_o_ciclo) = ?', [$codigo_modalidad])
        ->whereRaw('TRIM(codigo_grado) = ?', [$codigo_grado])
        ->whereRaw('TRIM(codigo_ann_lectivo) = ?', [$codigo_annlectivo])
        ->first();

    $tieneMatricula = !is_null($matricula);
    $idMatricula = $tieneMatricula ? $matricula->id_alumno_matricula : null;

    // 2. Verificar en tabla nota
    $cantidadNotas = 0;
    if ($tieneMatricula) {
        $cantidadNotas = DB::table('nota')
            ->where('codigo_alumno', $codigo_alumno)
            ->where('codigo_matricula', $idMatricula)
            ->count();
    }

    // 3. Verificar cuántas asignaturas debería tener según carga académica
    $asignaturasEsperadas = DB::table('a_a_a_bach_o_ciclo')
        ->whereRaw('TRIM(codigo_bach_o_ciclo) = ?', [$codigo_modalidad])
        ->whereRaw('TRIM(codigo_grado) = ?', [$codigo_grado])
        ->whereRaw('TRIM(codigo_ann_lectivo) = ?', [$codigo_annlectivo])
        ->count();

    return response()->json([
        'tiene_matricula'       => $tieneMatricula,
        'id_matricula'          => $idMatricula,
        'tiene_notas'           => ($cantidadNotas > 0),
        'cantidad_notas'        => $cantidadNotas,
        'asignaturas_esperadas' => $asignaturasEsperadas,
        'parametros_buscados'   => [
            'alumno'    => $codigo_alumno,
            'modalidad' => $codigo_modalidad,
            'grado'     => $codigo_grado,
            'ann'       => $codigo_annlectivo
        ]
    ]);
}

public function repararMatriculaNotas(Request $request)
{
    $codigo_alumno     = trim($request->input('codigo_alumno'));
    $codigo_modalidad  = trim($request->input('codigo_modalidad'));
    $codigo_grado      = trim($request->input('codigo_grado'));
    $codigo_seccion    = trim($request->input('codigo_seccion'));
    $codigo_turno      = trim($request->input('codigo_turno'));
    $codigo_annlectivo = trim($request->input('codigo_annlectivo'));

    try {
        return DB::transaction(function () use (
            $codigo_alumno, $codigo_modalidad, $codigo_grado,
            $codigo_seccion, $codigo_turno, $codigo_annlectivo
        ) {
            // 1. Verificar o crear la matrícula en alumno_matricula
            $matricula = DB::table('alumno_matricula')
                ->where('codigo_alumno', $codigo_alumno)
                ->whereRaw('TRIM(codigo_bach_o_ciclo) = ?', [$codigo_modalidad])
                ->whereRaw('TRIM(codigo_grado) = ?', [$codigo_grado])
                ->whereRaw('TRIM(codigo_ann_lectivo) = ?', [$codigo_annlectivo])
                ->first();

            if (!$matricula) {
                $id_matricula = DB::table('alumno_matricula')->insertGetId([
                    'codigo_alumno'       => $codigo_alumno,
                    'codigo_bach_o_ciclo' => $codigo_modalidad,
                    'codigo_grado'        => $codigo_grado,
                    'codigo_seccion'      => $codigo_seccion,
                    'codigo_turno'        => $codigo_turno,
                    'codigo_ann_lectivo'  => $codigo_annlectivo,
                ], 'id_alumno_matricula');
            } else {
                $id_matricula = $matricula->id_alumno_matricula;
            }

            // 2. Obtener todas las asignaturas de la carga académica del grado
            $asignaturasCarga = DB::table('a_a_a_bach_o_ciclo')
                ->select('codigo_asignatura', 'orden')
                ->whereRaw('TRIM(codigo_bach_o_ciclo) = ?', [$codigo_modalidad])
                ->whereRaw('TRIM(codigo_grado) = ?', [$codigo_grado])
                ->whereRaw('TRIM(codigo_ann_lectivo) = ?', [$codigo_annlectivo])
                ->orderBy('orden', 'asc')
                ->get();

            if ($asignaturasCarga->isEmpty()) {
                return response()->json([
                    'status'  => 'error',
                    'mensaje' => "No se puede reparar: no existe carga académica configurada en a_a_a_bach_o_ciclo para Modalidad $codigo_modalidad, Grado $codigo_grado, Año $codigo_annlectivo."
                ]);
            }

            // 3. Insertar en 'nota' SOLO las asignaturas que aún no estén registradas
            $insertadas = 0;
            foreach ($asignaturasCarga as $asig) {
                $codAsig = trim($asig->codigo_asignatura);

                $yaExisteNota = DB::table('nota')
                    ->where('codigo_alumno', $codigo_alumno)
                    ->where('codigo_matricula', $id_matricula)
                    ->whereRaw('TRIM(codigo_asignatura) = ?', [$codAsig])
                    ->exists();

                if (!$yaExisteNota) {
                    DB::table('nota')->insert([
                        'codigo_alumno'     => $codigo_alumno,
                        'codigo_matricula'  => $id_matricula,
                        'codigo_asignatura' => $codAsig,
                        'orden'             => $asig->orden
                    ]);
                    $insertadas++;
                }
            }

            return response()->json([
                'status'     => 'success',
                'insertadas' => $insertadas,
                'mensaje'    => "Reparación completada. Matrícula ID: $id_matricula. Asignaturas agregadas a nota: $insertadas."
            ]);
        });
    } catch (\Exception $e) {
        return response()->json([
            'status'  => 'error',
            'mensaje' => 'Error al reparar: ' . $e->getMessage()
        ], 500);
    }
}



}
