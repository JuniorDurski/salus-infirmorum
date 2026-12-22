<?php
// Exámenes del informe: [nombre, valor, unidad, referencia]. Los usan el PDF y el editor de resultados.
// El nombre es la clave con la que se guarda el resultado: no cambiarlo (tampoco sus espacios).
    $examenes = [
        "HEMATOLOGIA" => [
            "SERIE ROJA" => [
                ["Recuento de Glóbulos Rojos", 
                                $rojos, "mill/mm3", "Hombre:(4.5 - 6.0 ) Mujer:( 4.2 - 5.4 )"],
                ["Hemoglobina", $hemoglobina, "g/dL", "Hombre: ( 14 - 18 ) Mujer: ( 13 - 15 )"],
                ["Hematocrito", $hematocrito, "%", "Hombre: ( 42 - 54 ) Mujer: ( 38 - 46 )"],
                ["VCM",         $vcm, "fL", "(79 - 93.3)"],
                ["HCM",         $hcm, "pg", "(26.7 - 31.9)"],
                ["CHCM",        $chcm, "g/dL", "(30,0 - 35,0)"]
            ],
            "SERIE BLANCA" => [
                ["Recuento de Glóbulos Blancos", $blanco, "/uL", "( 4.000 - 10.000 )"],
                ["Linfoblasto",     "0", "", ""],
                ["Mieloblasto",     "0", "", ""],
                ["Promielocito",    "0", "", ""],
                ["Mielocitos",      "0", "", "K/uL"],
                ["Metamielocitos",  "0", "", "K/uL"],
                ["Cayados",         "0", "", "K/uL"],
                ["Segmentados",     $seg, "%", "( 50 - 70)"],
                ["Linfocitos",      $linfo, "%", "( 20 - 40 )"],
                ["Monocitos",       $mono, "%", "( 0 - 10 )"],
                ["Eosinófilos",     "0", "%", "( 0 - 4 )"],
                ["Basófilos",       "0", "%", "( 0 - 2 )"]
            ],
            "SERIE PLAQUETARIA" => [
                ["Recuento de Plaquetas", $plaqueta, "uL", "150.000 - 450.000"],
            ],
            "VELOCIDAD DE SEDIMENTACIÓN GLOBULAR (V.S.G)" => [
                [ "1era Hora",    $hora1, "mm3/hora", "HASTA 12"],
                [ "2da Hora",     $hora2, "mm3/hora", " HASTA 20"]
            ]
        ],
        "COAGULACION" => [
            "" => [
                ["Fibrinogeno",     $fibrinogeno, "mg/dl", "( 200 - 400 )"]
            ],
            "TP Y TTP" => [
                ["Tiempo de Protrombina (TP)",      $tp, "segundos", "11 - 13seg 70 - 100%act"],
                ["Tiempo de Tromboplastina Parcial Activada (TTPA)",    $ttpa, "segundos", "30-40 seg"],
                ["Grupo Sanguineo y Factor Rh",      $tipi, "", ""]
            ]
        ],
        "QUIMICA SANGUINEA" => [
            "" => [
                ["GLUCOSA",             $glu, "mg/dl", "70 - 110 <br>Prediabetes: 100 - 125 <br>ADA 2020"],
                ["UREA",                $urea, "mg/dl", "10 - 50"],
                ["CREATININA",          $crea, "mg/dl", "0,8 - 1,4"],
                ["ACIDO URICO",         $au, "", "H: 2,5 - 6,0 M: 1,5 - 5,0"],
                ["GOT (AST) CINETICO",  $got, "U/L", "H: hasta 42 <br>M: hasta 32<br>"],
                ["GPT (ALT) CINETICO",  $gpt, "U/L", "H: hasta 42 <br>M: hasta 32<br>"],
                ["FOSFATASA ALCALINA",  $fa, "U/L", "Adultos: 65 - 300 Niños: hasta 645"]
            ],
            "PERFIL LIPIDICO" => [
                ["COLESTEROL",          $col, "mg/dl", "Deseable: menor a 190, <br>riesgo medio: 190 -239, <br>riesgo alto: > 239"],
                ["TRIGLICERIDOS",       $tri, "mg/dl", "Sospechoso: sobre 150. <br>Elevado: sobre 200"],
                ["COLESTEROL HDL",      $hdl, "mg/dl", "35 - 65"],
                ["COLESTEROL LDL",      $ldl, "mg/dl", "Favorable menor de 150"],
                ["COLESTEROL VLDL",     $vldl, "mg/dl", "5 - 40"]
            ],
            "BILIRRUBINA" => [
                ["BILIRRUBINA TOTAL",       $bilTot, "mg/dl", "Adultos: hasta 1.1 <br>Recién nacido, hasta 5 <br>5 días, hasta 12 <br>1 mes, hasta 1.5"],
                ["BILIRRUBINA DIRECTA",     $bilDir, "mg/dl", "Hasta 0,25"],
                ["BILIRRUBINA INDIRECTA",   $bilInd, "mg/dl", "Hasta 0,85"]
            ]
        ],
        "SEROLOGIA" => [
            "" => [
                ["HIV<br>
                METODO: Inmunoensayo Enzimatico HIV 1-2 ( Ag)",   "NO REACTIVO ", "", "NO REACTIVO<br>METODO: ELISA"]
            ]
        ],
        "CITOQUÍMICO URINARIO" => [
            "" => [
                ["COLOR",       $color, "", ""],
                ["ASPECTO",     $aspecto, "", ""],
                ["DENSIDAD",    $densidad, "", ""],
                ["PH",          $ph, "", ""],
                ["REACCION",    $reac, "", ""],
                ["SEDIMENTO MICROSCÓPICO",  "REGULAR", "", ""],
                ["ESTERASA LEUCOCITARIA",   "Negativo", "", ""],
                ["HEMATIES",                "-", "", ""],
                ["SANGRE (HEMOGLOBINA)",    "-", "", ""],
                ["NITRITOS",                "Negativo", "", ""],
                ["PROTEINAS",               "No Detectable", "", ""],
                ["GLUCOSA",                 "No Detectable", "", ""],
                ["CUERPOS CETONICOS",       "No Detectable", "", ""],
                ["BILIRRUBINA",             "No Detectable", "", ""],
                ["UROBILINOGENO",           "Normal", "", ""],
                ["HEMOGLOBINA",             "No Detectable", "", ""]
            ],
            "EXAMEN MICROSCÓPICO DEL SEDIMENTO" => [
                ["CELULAS EPITELIALES PLANAS",      $epi, "", ""],
                ["LEUCOCITOS",                      $leu, "", ""],
                ["HEMATIES",                        $hema, "", ""],
                ["CILINDROS HIALINOS",              "-", "", ""],
                ["BACTERIAS",                       "( - )", "", ""],
                ["CILINDRO HIALINO GRANULOSO",      "-", "", ""],
                ["CELULAS HEPITELIALES REDONDAS",   "-", "", ""],
                ["CILINDROS GRANULOSOS",            "Negativo", "", ""],
                ["MUCUS",                           "( - )", "", ""],
                ["TRICHOMONAS",                     "( - )", "", ""],
                ["PIOCITOS",                        "Negativo", "", ""]
            ]
        ],
        "HECES SIMPLES" => [
            "EXAMEN PARASITOLOGICO" => [
                ["VERMES",   "NO SE OBSERVARON FORMAS PARASITARIAS EN LA MUESTRA ANALIZADA", 
                    "", ""],
                ["PROTOZOARIOS",    "NO SE OBSERVARON FORMAS PARASITARIAS EN LA MUESTRA ANALIZADA", 
                    "", "POR CAMPO"]

            ]
        ],
        "ESPECIALES" => [
            "" => [        
                ["VDRL (cuantitativo)", "NO REACTIVO", "", "NO REACTIVO 
                    <br>-MÉTODO: Floculación
                    <br>-Este resultado indica el estado serológico del paciente y debe ser asociado a la historia clínica y epidemiológica. 
                    <br>-FALSO NEGATIVO: Puede ocurrir en la Sífilis Tardía.
                    <br>-FALSO POSITIVO: Puede ocurrir en ancianos, portadores de enfermedades autoinmunes, malaria, mononucleosis, brucelosis, hepatitis, lepra, portadores de HIV, embarazadas, drogadictos, e infecciones bacterianas"],

                ["ASTO - ANTIESTREPTOLISINA, SANGRE", "INFERIOR A 200 U/ml", "UI/ml", "INFERIOR A 200 U/ml"],
                ["PCR Proteina C Reactiva - sangre", "Inferior a 6 mg/L", 
                    "mg/L", "Inferior a 6 mg/L <br>METODO: Aglutinacion de latex"],
                ["HEPATITIS A (HAV), ANTICUERPOS IgG", "NEGATIVO", "", "NEGATIVO<br>Inmunocromatografia"],
                ["HEPATITIS A (HAV), ANTICUERPOS IgM", "NEGATIVO", "", "NEGATIVO<br>Inmunocromatografia"],

                ["HEPATITIS B ANTIGENO DE SUPERFICIE (Hbs Ag)", "No Reactivo: Inferior a 1.00 ", 
                    "", "No Reactivo: Inferior a 1.00 <br>Reactivo: Superior a 1.00 <br>METODO: Quimioluminiscencia"],

                ["HEPATITIS C, SANGRE", "NEGATIVO", "", "NEGATIVO"],
                
            ]
        ],
        "ESPECIALES 5 DROGAS" => [
            "" => [        

                ["COCAINA EN ORINA", "NEGATIVO", "", "NEGATIVO
                                            <br>SENSIBILIDAD: 300 ng/mL
                                            <br>METODO: INMUNOCROMATOGRAFICO"],
                ["MARIHUANA EN ORINA", "NEGATIVO", "", "NEGATIVO
                                            <br>SENSIBILIDAD: 50 ng/mL
                                            <br>METODO: INMUNOCROMATOGRAFICO"],
                ["OPIACEOS, MORFINAS EN ORINA", "NEGATIVO", "", "NEGATIVO
                                            <br>SENSIBILIDAD: 300 ng/mL
                                            <br>METODO: INMUNOCROMATOGRAFICO"],
                ["ANFETAMINAS", "NEGATIVO", "", "NEGATIVO
                                            <br>SENSIBILIDAD: 1.000 ng/mL
                                            <br>METODO: INMUNOCROMATOGRAFICO"],
                ["BENZODIAZEPINAS, CUALITATIVO, ORINA (DROGAS DE ABUSO)", "NEGATIVO", "", "NEGATIVO
                                            <br>SENSIBILIDAD: 1.000 ng/mL
                                            <br>METODO: INMUNOCROMATOGRAFICO"],

            ]
        ]
    ];
