<?php
require_once 'includes/db_connection.php';
$territories = [];
$res_terr = $conn->query("SELECT id_territorio, territorio FROM TERRITORIOS WHERE id_territorio > 0");
while($t = $res_terr->fetch_assoc()) {
    $territories[$t['id_territorio']] = ['territorio' => $t['territorio'], 'rojos' => 0, 'verdes' => 0, 'total' => 0];
}

$stages = [
    'alcance' => [
        'table' => 'ETAPA_ALCANCE', 'obrero_col' => 'cedula_hacedor', 'exclude' => [4, 5], 
        'f_est' => 'fecha_ultimo_estatus_alcance', 'f_cont' => 'fecha_ultimo_contacto',
        'estatus_table' => 'ESTATUS_DE_ALCANCE', 'estatus_id_col' => 'estatus_alcance_id'
    ],
    'acompanamiento' => [
        'table' => 'ETAPA_ACOMPANAMIENTO', 'obrero_col' => 'cedula_acompanante', 'exclude' => [5, 6, 7], 
        'f_est' => 'fecha_ultimo_estatus_acompanamiento', 'f_cont' => 'fecha_ultimo_contacto',
        'estatus_table' => 'ESTATUS_DE_ACOMPANAMIENTO', 'estatus_id_col' => 'estatus_acompanamiento_id'
    ],
    'formacion' => [
        'table' => 'ETAPA_FORMACION', 'obrero_col' => 'cedula_mentor', 'exclude' => [6, 7], 
        'f_est' => 'fecha_ultimo_estatus_formacion', 'f_cont' => 'fecha_ultimo_contacto',
        'estatus_table' => 'ESTATUS_DE_FORMACION', 'estatus_id_col' => 'estatus_formacion_id'
    ]
];

foreach ($stages as $stg => $map) {
    $exclude_str = implode(',', $map['exclude']);
    $sql = "SELECT o.territorio_id, et.{$map['f_est']} as f_est, et.{$map['f_cont']} as f_cont,
                   COALESCE(s.estatus, '') as status_name
            FROM {$map['table']} et
            JOIN OBREROS o ON et.{$map['obrero_col']} = o.cedula
            LEFT JOIN {$map['estatus_table']} s ON et.{$map['estatus_id_col']} = s.id
            WHERE o.activo = 1 AND (et.{$map['estatus_id_col']} NOT IN ($exclude_str) OR et.{$map['estatus_id_col']} IS NULL)";
    
    $res = $conn->query($sql);
    if (!$res) {
        echo "Query failed for $stg: " . $conn->error . "\n";
        continue;
    }
    echo "Found " . $res->num_rows . " rows for $stg\n";
}
echo "Done.\n";
