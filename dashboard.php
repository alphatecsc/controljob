<?php
session_start();
if (!isset($_SESSION['id_funcionario'])) {
    header('Location: login.php');
    exit;
}
require_once 'conexao.php';

$id_funcionario = $_SESSION['id_funcionario'];
$stmt = $pdo->prepare('SELECT * FROM funcionarios WHERE id = ?');
$stmt->execute([$id_funcionario]);
$func = $stmt->fetch();

// ----------------------------------------------------
// DADOS DO FUNCIONÁRIO E CONFIGURAÇÕES
// ----------------------------------------------------
$salario_base = (float)$func['salario_clt'];
$email = $func['email'];
$nome_completo = $func['nome_funcionario'] ?? 'Funcionário';
$primeiro_nome = explode(' ', trim($nome_completo))[0];
$nome_empresa = $func['nome_empresa'] ?? 'Empresa Não Informada';
$jornada_horas_dia = (float)($func['jornada_horas_dia'] ?? 8.00); // Horas padrão do dia
$horas_mensais = 220; // Padrão CLT

// CAMPOS DE DESCONTO
$outros_descontos_fixos = (float)($func['outros_descontos_fixos'] ?? 0.00);
$vale_transporte_sim_nao = (int)($func['vale_transporte_sim_nao'] ?? 0);
$vale_alimentacao_valor = (float)($func['vale_alimentacao_valor'] ?? 0.00);
$vale_alimentacao_desc_perc = (float)($func['vale_alimentacao_desc_perc'] ?? 0.00);


// ----------------------------------------------------
// FUNÇÕES DE CÁLCULO
// ----------------------------------------------------
function calcularFGTS($salario) { return $salario * 0.08; }

function calcularINSS($salario) {
    // Tabela progressiva do INSS 2024 (Exemplo)
    $faixas = [
        ['limite' => 1412.00, 'aliquota' => 0.075],
        ['limite' => 2666.68, 'aliquota' => 0.09],
        ['limite' => 4000.03, 'aliquota' => 0.12],
        ['limite' => 7786.02, 'aliquota' => 0.14]
    ];
    $desconto = 0;
    $anterior = 0;
    $teto = 7786.02;
    $salario_calculo = min($salario, $teto);
    
    foreach ($faixas as $faixa) {
        $limite = $faixa['limite'];
        $aliquota = $faixa['aliquota'];
        if ($salario_calculo > $anterior && $anterior < $teto) {
            if ($salario_calculo > $limite) {
                $desconto += ($limite - $anterior) * $aliquota;
                $anterior = $limite;
            } else {
                $desconto += ($salario_calculo - $anterior) * $aliquota;
                break;
            }
        }
    }
    return $desconto;
}

function calcularIRRF($base_calculo, $dependentes = 0) {
    // Tabela IRRF 2024 (Exemplo)
    $deducao_dependente = 189.59 * $dependentes;
    $base_liquida = $base_calculo - $deducao_dependente;

    $faixas = [
        ['limite' => 2259.20, 'aliquota' => 0.00, 'deducao' => 0.00], // Isento
        ['limite' => 2826.65, 'aliquota' => 0.075, 'deducao' => 169.44],
        ['limite' => 3751.05, 'aliquota' => 0.15, 'deducao' => 381.44],
        ['limite' => 4664.68, 'aliquota' => 0.225, 'deducao' => 662.77],
        ['limite' => INF, 'aliquota' => 0.275, 'deducao' => 896.00]
    ];
    
    if ($base_liquida <= $faixas[0]['limite']) { return 0.00; }

    foreach ($faixas as $faixa) {
        if ($base_liquida <= $faixa['limite']) {
            return ($base_liquida * $faixa['aliquota']) - $faixa['deducao'];
        }
    }
    $ultima_faixa = end($faixas);
    return ($base_liquida * $ultima_faixa['aliquota']) - $ultima_faixa['deducao'];
}

function calcularDSR($valor_total_horas_extras) {
    $dias_uteis_media = 22;
    $dias_dsr_media = 4.5;
    if ($valor_total_horas_extras > 0) {
        $dsr_he = $valor_total_horas_extras * ($dias_dsr_media / $dias_uteis_media);
        return $dsr_he;
    }
    return 0;
}

function adicionalHoraExtra($hora_extra, $valor_hora, $tipo_extra = 50) {
    return $hora_extra * $valor_hora * (1 + $tipo_extra / 100);
}


// ----------------------------------------------------
// MANIPULAÇÃO DE PONTO E REGISTROS
// ----------------------------------------------------

// Processa Adicionar Batida (incluindo folga e falta)
if (isset($_POST['add_batida_manual'])) {
    $tipo = $_POST['tipo_manual'];
    $data_hora = $_POST['data_hora_manual'] ?? null;
    $data_folga_falta = $_POST['data_folga_falta'] ?? null;
    $data_registro = $data_hora ?: $data_folga_falta; // Prioriza data/hora se for batida normal, senão a data da folga/falta

    // Tipo 'folga' e 'falta' não precisam de horário (data_hora_manual)
    if ($data_registro && in_array($tipo, ['folga', 'falta'])) {
        // Para folga/falta, registra no banco com o tipo, mas a hora é opcional/padrão
        $stmt = $pdo->prepare('INSERT INTO pontos (id_funcionario, tipo, data_hora) VALUES (?, ?, ?)');
        // Se for folga/falta, armazena a data, usando 00:00:00 como hora
        $data_registro_formatado = date('Y-m-d 00:00:00', strtotime($data_registro));
        
        // Verifica se já existe um registro de folga/falta para esta data, evitando duplicidade
        $stmt_check = $pdo->prepare('SELECT COUNT(*) FROM pontos WHERE id_funcionario = ? AND tipo IN (\'folga\', \'falta\') AND DATE(data_hora) = DATE(?)');
        $stmt_check->execute([$id_funcionario, $data_registro_formatado]);
        if ($stmt_check->fetchColumn() == 0) {
            $stmt->execute([$id_funcionario, $tipo, $data_registro_formatado]);
        }
        header('Location: dashboard.php');
        exit;
    }
    // Para entradas/saídas, precisa da data e hora
    else if ($data_hora && $tipo && !in_array($tipo, ['folga', 'falta'])) {
        $stmt = $pdo->prepare('INSERT INTO pontos (id_funcionario, tipo, data_hora) VALUES (?, ?, ?)');
        $stmt->execute([$id_funcionario, $tipo, $data_hora]);
        header('Location: dashboard.php');
        exit;
    }
}

// Lógicas de bater_ponto, ajustar_batida, e anotacao (Mantidas)
if (isset($_POST['bater_ponto'])) {
    $tipo = $_POST['tipo'];
    $stmt = $pdo->prepare('INSERT INTO pontos (id_funcionario, tipo, data_hora) VALUES (?, ?, NOW())');
    $stmt->execute([$id_funcionario, $tipo]);
    header('Location: dashboard.php');
    exit;
}
if (isset($_POST['ajustar_batida'])) {
    $id_ponto = $_POST['id_ponto'];
    $novo_dt = $_POST['nova_data_hora'];
    if ($id_ponto && $novo_dt) {
        $stmt = $pdo->prepare('UPDATE pontos SET data_hora = ? WHERE id = ? AND id_funcionario = ?');
        $stmt->execute([$novo_dt, $id_ponto, $id_funcionario]);
        header('Location: dashboard.php');
        exit;
    }
}
if (isset($_POST['anotacao'])) {
    $texto = $_POST['texto'];
    $stmt = $pdo->prepare('SELECT id FROM anotacoes WHERE id_funcionario = ?');
    $stmt->execute([$id_funcionario]);
    
    if ($stmt->fetch()) {
        $stmt = $pdo->prepare('UPDATE anotacoes SET texto = ? WHERE id_funcionario = ?');
        $stmt->execute([$texto, $id_funcionario]);
    } else {
        $stmt = $pdo->prepare('INSERT INTO anotacoes (id_funcionario, texto) VALUES (?, ?)');
        $stmt->execute([$id_funcionario, $texto]);
    }
    header('Location: dashboard.php');
    exit;
}
$stmt = $pdo->prepare('SELECT texto FROM anotacoes WHERE id_funcionario = ?');
$stmt->execute([$id_funcionario]);
$anotacao = $stmt->fetchColumn() ?: "";


// PONTOS DO MÊS
$stmt = $pdo->prepare('SELECT * FROM pontos WHERE id_funcionario = ? AND MONTH(data_hora) = MONTH(CURDATE()) AND YEAR(data_hora) = YEAR(CURDATE()) ORDER BY data_hora');
$stmt->execute([$id_funcionario]);
$pontos_mes = $stmt->fetchAll();

$batidas_por_dia = [];
$dias_folga_cont = []; // Usado para garantir que folgas/faltas sejam contadas apenas uma vez por dia
$dias_falta = 0;
$dias_folga = 0;

foreach ($pontos_mes as $ponto) {
    $dia = substr($ponto['data_hora'], 0, 10);
    
    if ($ponto['tipo'] === 'folga' || $ponto['tipo'] === 'falta') {
        if (!isset($dias_folga_cont[$dia])) {
            if ($ponto['tipo'] === 'folga') {
                $dias_folga++;
            } else {
                $dias_falta++;
            }
            $dias_folga_cont[$dia] = $ponto['tipo'];
        }
        continue;
    }
    
    if (!isset($batidas_por_dia[$dia])) $batidas_por_dia[$dia] = ['entrada'=>null, 'saida_intervalo'=>null, 'volta_intervalo'=>null, 'saida_fim'=>null, 'ids'=>[]];
    $batidas_por_dia[$dia][$ponto['tipo']] = $ponto['data_hora'];
    $batidas_por_dia[$dia]['ids'][$ponto['tipo']] = $ponto['id'];
}

$horas_trabalhadas_geral = 0;
$horas_extras_geral = 0;
$padrao_jornada = $jornada_horas_dia;
$valor_hora = $salario_base / $horas_mensais; // Usando 220h
$horas_extras_por_dia = [];

foreach ($batidas_por_dia as $dia => $batidas) {
    if (isset($batidas['entrada'], $batidas['saida_intervalo'], $batidas['volta_intervalo'], $batidas['saida_fim']) &&
        $batidas['entrada'] && $batidas['saida_intervalo'] && $batidas['volta_intervalo'] && $batidas['saida_fim']
    ) {
        $inicio = strtotime($batidas['entrada']);
        $saida_intervalo = strtotime($batidas['saida_intervalo']);
        $volta_intervalo = strtotime($batidas['volta_intervalo']);
        $fim = strtotime($batidas['saida_fim']);
        
        $trabalho_manha = $saida_intervalo - $inicio;
        $trabalho_tarde = $fim - $volta_intervalo;
        $total_trabalhado = ($trabalho_manha + $trabalho_tarde) / 3600; 
        
        $horas_trabalhadas_geral += $total_trabalhado;
        
        $excedente = 0;
        if ($total_trabalhado > $padrao_jornada) {
            $excedente = $total_trabalhado - $padrao_jornada;
            $horas_extras_geral += $excedente;
            $horas_extras_por_dia[$dia] = $excedente;
        } else {
            $horas_extras_por_dia[$dia] = 0;
        }
    } else {
        $horas_extras_por_dia[$dia] = 0;
    }
}

// ----------------------------------------------------
// CÁLCULOS SALARIAIS FINAIS
// ----------------------------------------------------
$inss = calcularINSS($salario_base);
$fgts = calcularFGTS($salario_base);

// Desconto por Falta (Calculado por dia)
$desconto_falta = $dias_falta * ($salario_base / 30);
$salario_base_liquido = $salario_base - $desconto_falta;

// Adicionais
$total_horas_extras = $horas_extras_geral;
$valor_horas_extras = adicionalHoraExtra($total_horas_extras, $valor_hora, 50);

// DSR sobre Horas Extras
$dsr_sobre_he = calcularDSR($valor_horas_extras);

// Base de Cálculo do IRRF (Salário Base Ajustado + Extras + DSR - INSS)
$base_irrf = $salario_base_liquido + $valor_horas_extras + $dsr_sobre_he - $inss;
$irrf = calcularIRRF($base_irrf, 0);

// DESCONTOS
$desc_vt = ($vale_transporte_sim_nao == 1) ? $salario_base * 0.06 : 0; 
$desc_va = $vale_alimentacao_valor * (min(20, $vale_alimentacao_desc_perc) / 100);
$desc_outros = $outros_descontos_fixos;

// SOMA TOTAL DOS DESCONTOS (Incluindo Falta)
$total_descontos = $inss + $irrf + $desc_vt + $desc_va + $desc_outros + $desconto_falta;

// PREVISÃO SALARIAL LÍQUIDA
$ganhos_brutos = $salario_base + $valor_horas_extras + $dsr_sobre_he;
$previsao_salarial = $ganhos_brutos - $total_descontos;


// ----------------------------------------------------
// DADOS PARA O GRÁFICO (Chart.js)
// ----------------------------------------------------
$data_grafico = [
    'Salário Base' => $salario_base,
    'Horas Extras' => $valor_horas_extras + $dsr_sobre_he,
    'Total Bruto' => $ganhos_brutos,
];

$descontos_grafico = [
    'INSS' => $inss,
    'IRRF' => $irrf,
    'VT' => $desc_vt,
    'VA/VR' => $desc_va,
    'Faltas' => $desconto_falta,
    'Outros' => $desc_outros,
];

$data_grafico_json = json_encode($data_grafico);
$descontos_grafico_json = json_encode($descontos_grafico);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Sistema de Ponto</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@3.7.1/dist/chart.min.js"></script>
    <style>
        .card-bg { background-color: #ffffff; }
        .bg-custom-gray { background-color: #f0f4f8; }
        .ajuste-td { position: relative; padding: 12px; cursor: pointer; border: 1px solid #dee2e6; min-width: 120px; }
        .ajuste-form { 
            display: none; 
            position: absolute;
            top: -100px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 100;
            background: #fff;
            padding: 10px;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            width: 260px;
        }
        .ajuste-form .form-control { font-size: 0.875rem; padding: 0.25rem 0.5rem; }
        .ajuste-form .btn { font-size: 0.875rem; padding: 0.25rem 0.5rem; }
    </style>
    <script>
        function toggleAjusteForm(id) {
            const form = document.getElementById('ajuste-form-' + id);
            const button = document.getElementById('ajuste-btn-' + id);

            document.querySelectorAll('.ajuste-form').forEach(f => f.style.display = 'none');
            document.querySelectorAll('.ajuste-btn').forEach(b => b.style.display = 'inline');

            if (form.style.display === 'none' || form.style.display === '') {
                form.style.display = 'block';
                button.style.display = 'none';
            } else {
                form.style.display = 'none';
                button.style.display = 'inline';
            }
        }
        
        // Função para mostrar/esconder campos de data/hora no ponto manual
        function toggleManualFields() {
            const tipo = document.getElementById('tipo_manual_select').value;
            const camposHora = document.getElementById('campos-hora');
            const camposDia = document.getElementById('campos-dia');

            if (tipo === 'folga' || tipo === 'falta') {
                camposHora.classList.add('d-none');
                camposDia.classList.remove('d-none');
            } else {
                camposHora.classList.remove('d-none');
                camposDia.classList.add('d-none');
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            // Inicializa a visibilidade correta
            toggleManualFields();
            
            // --- GRÁFICO DE GANHOS ---
            const ctxGanhos = document.getElementById('chartGanhos');
            new Chart(ctxGanhos, {
                type: 'bar',
                data: {
                    labels: Object.keys(<?= $data_grafico_json ?>),
                    datasets: [{
                        label: 'Valores em R$',
                        data: Object.values(<?= $data_grafico_json ?>),
                        backgroundColor: [
                            '#4c51bf', // Salário Base
                            '#38a169', // Horas Extras
                            '#2b6cb0'  // Total Bruto
                        ],
                        borderColor: [
                            '#303387',
                            '#276749',
                            '#1a4371'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { display: false },
                        title: { display: true, text: 'Distribuição dos Ganhos Brutos' }
                    },
                    scales: { y: { beginAtZero: true } }
                }
            });

            // --- GRÁFICO DE DESCONTOS (Doughnut) ---
            const ctxDescontos = document.getElementById('chartDescontos');
            new Chart(ctxDescontos, {
                type: 'doughnut',
                data: {
                    labels: Object.keys(<?= $descontos_grafico_json ?>),
                    datasets: [{
                        label: 'Descontos em R$',
                        data: Object.values(<?= $descontos_grafico_json ?>),
                        backgroundColor: [
                            '#dd6b20', // INSS
                            '#e53e3e', // IRRF
                            '#4299e1', // VT
                            '#6b46c1', // VA/VR
                            '#38a169', // Faltas
                            '#a0aec0'  // Outros
                        ],
                        hoverOffset: 4
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: { position: 'right' },
                        title: { display: true, text: 'Composição dos Descontos' }
                    }
                }
            });
        });
    </script>
</head>
<body class="bg-custom-gray min-h-screen p-4">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-5 border-bottom pb-3">
            <div>
                <h1 class="text-4xl font-extrabold text-gray-800">Olá, <?= htmlspecialchars($primeiro_nome) ?>! 👋</h1>
                <p class="text-gray-500">Dashboard de Ponto e Previsão Salarial da **<?= htmlspecialchars($nome_empresa) ?>**</p>
            </div>
            <div>
                <?php
                    $stmt_gestor = $pdo->prepare('SELECT nivel_acesso FROM funcionarios WHERE id = ?');
                    $stmt_gestor->execute([$id_funcionario]);
                    if ($stmt_gestor->fetchColumn() == 1):
                ?>
                    <a href="gestor.php" class="btn btn-primary btn-lg me-2 shadow-sm">⚙️ Área do Gestor</a>
                <?php endif; ?>
                <a href="logout.php" class="btn btn-danger btn-lg shadow-sm">🚪 Sair</a>
            </div>
        </div>

        <div class="row mb-5">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-bg shadow-lg border-0 h-100 p-3">
                    <div class="card-body">
                        <h5 class="font-bold text-sm text-indigo-600">💵 SALÁRIO LÍQUIDO (PREVISTO)</h5>
                        <p class="text-4xl font-bold text-green-600 mt-1">R$ <?= number_format($previsao_salarial, 2, ',', '.') ?></p>
                        <p class="text-xs text-gray-500">Total com todos os ganhos e descontos.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-bg shadow-lg border-0 h-100 p-3">
                    <div class="card-body">
                        <h5 class="font-bold text-sm text-indigo-600">⏱️ HORAS EXTRAS ACUMULADAS</h5>
                        <p class="text-4xl font-bold text-indigo-600 mt-1"><?= number_format($total_horas_extras, 2, ',', '.') ?>h</p>
                        <p class="text-xs text-gray-500">R$ +<?= number_format($valor_horas_extras, 2, ',', '.') ?> em adicionais.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-bg shadow-lg border-0 h-100 p-3">
                    <div class="card-body">
                        <h5 class="font-bold text-sm text-indigo-600">❌ DIAS DE FALTA</h5>
                        <p class="text-4xl font-bold text-red-600 mt-1"><?= $dias_falta ?></p>
                        <p class="text-xs text-gray-500">R$ -<?= number_format($desconto_falta, 2, ',', '.') ?> em desconto salarial.</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="card card-bg shadow-lg border-0 h-100 p-3">
                    <div class="card-body">
                        <h5 class="font-bold text-sm text-indigo-600">✅ DIAS DE FOLGA/ATESTADO</h5>
                        <p class="text-4xl font-bold text-green-500 mt-1"><?= $dias_folga ?></p>
                        <p class="text-xs text-gray-500">Dias com registro de folga no mês.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-5">
            <div class="col-lg-6 mb-4">
                <div class="card card-bg shadow-lg border-0 p-4 h-100">
                    <canvas id="chartGanhos"></canvas>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div class="card card-bg shadow-lg border-0 p-4 h-100">
                    <canvas id="chartDescontos"></canvas>
                </div>
            </div>
        </div>

        <div class="row mb-5">
             <div class="col-lg-6 mb-4">
                <div class="card card-bg shadow-lg border-0 p-4 h-100">
                    <h3 class="card-title fw-bold mb-4 text-lg text-gray-700">📋 Detalhes do Cálculo Salarial</h3>
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item bg-transparent fw-bold text-primary">GANHOS BRUTOS: <b class="float-end">R$ <?= number_format($ganhos_brutos, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">Salário Base (CLT): <b class="float-end">R$ <?= number_format($salario_base, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">Adicional Horas Extras: <b class="text-success float-end">R$ +<?= number_format($valor_horas_extras, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">DSR s/ H.E.: <b class="text-success float-end">R$ +<?= number_format($dsr_sobre_he, 2, ',', '.') ?></b></li>
                        
                        <li class="list-group-item bg-transparent mt-3 fw-bold text-danger">DESCONTOS: <b class="float-end">R$ -<?= number_format($total_descontos, 2, ',', '.') ?></b></li>
                        
                        <li class="list-group-item bg-transparent">Desconto INSS: <b class="text-danger float-end">R$ -<?= number_format($inss, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">Desconto IRRF: <b class="text-danger float-end">R$ -<?= number_format($irrf, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">Desconto Faltas (<?= $dias_falta ?> dia(s)): <b class="text-danger float-end">R$ -<?= number_format($desconto_falta, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">Desconto VT (6%): <b class="text-danger float-end">R$ -<?= number_format($desc_vt, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">Desconto VA/VR: <b class="text-danger float-end">R$ -<?= number_format($desc_va, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent">Outros Descontos: <b class="text-danger float-end">R$ -<?= number_format($desc_outros, 2, ',', '.') ?></b></li>
                        
                        <li class="list-group-item bg-transparent mt-3 fw-bold text-green-600 border-top pt-3">SALÁRIO LÍQUIDO: <b class="h5 float-end">R$ <?= number_format($previsao_salarial, 2, ',', '.') ?></b></li>
                        <li class="list-group-item bg-transparent text-sm">FGTS (a depositar): <b class="text-muted float-end">R$ <?= number_format($fgts, 2, ',', '.') ?></b></li>
                    </ul>
                </div>
            </div>
            
            <div class="col-lg-6 mb-4">
                <div class="card card-bg shadow-lg border-0 h-100 p-4">
                    <h3 class="card-title fw-bold mb-4 text-lg text-gray-700">⏱️ Bater Ponto Agora</h3>
                    <form method="post">
                        <div class="d-grid gap-2">
                            <button type="submit" name="bater_ponto" class="btn btn-success btn-lg fw-bold shadow-sm"><input type="hidden" name="tipo" value="entrada">✓ Início de Jornada</button>
                            <button type="submit" name="bater_ponto" class="btn btn-warning btn-lg fw-bold shadow-sm"><input type="hidden" name="tipo" value="saida_intervalo">↓ Saída Intervalo</button>
                            <button type="submit" name="bater_ponto" class="btn btn-info btn-lg fw-bold shadow-sm"><input type="hidden" name="tipo" value="volta_intervalo">↑ Volta Intervalo</button>
                            <button type="submit" name="bater_ponto" class="btn btn-danger btn-lg fw-bold shadow-sm"><input type="hidden" name="tipo" value="saida_fim">✗ Fim de Jornada</button>
                        </div>
                    </form>
                    
                    <h3 class="card-title fw-bold my-4 text-lg text-gray-700">➕ Registro Manual (Esquecimento, Falta, Folga)</h3>
                    <form method="post" class="bg-gray-100 rounded p-3 border">
                        <div class="mb-3">
                            <label class="form-label fw-bold">Tipo de Registro:</label>
                            <select name="tipo_manual" id="tipo_manual_select" class="form-select" required onchange="toggleManualFields()">
                                <option value="">-- Selecione --</option>
                                <option value="entrada">Entrada (Com Horário)</option>
                                <option value="saida_intervalo">Saída Intervalo (Com Horário)</option>
                                <option value="volta_intervalo">Volta Intervalo (Com Horário)</option>
                                <option value="saida_fim">Fim de Jornada (Com Horário)</option>
                                <option value="folga">Dia de Folga/Atestado (Só Data)</option>
                                <option value="falta">Dia de Falta (Só Data)</option>
                            </select>
                        </div>

                        <div id="campos-hora" class="mb-3">
                            <label class="form-label fw-bold">Data e Hora (Para Batida de Ponto):</label>
                            <input type="datetime-local" name="data_hora_manual" class="form-control">
                        </div>

                        <div id="campos-dia" class="mb-3 d-none">
                            <label class="form-label fw-bold">Data do Evento (Para Folga/Falta):</label>
                            <input type="date" name="data_folga_falta" class="form-control" value="<?= date('Y-m-d') ?>">
                        </div>
                        
                        <button type="submit" name="add_batida_manual" class="btn btn-primary w-100 fw-bold shadow-sm mt-2">Registrar</button>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="row mb-5">
             <div class="col-lg-12">
                 <div class="card card-bg shadow-lg border-0 p-4">
                    <h3 class="card-title fw-bold mb-4 text-lg text-gray-700">📝 Anotações do Mês</h3>
                    <form method="post">
                        <div class="mb-3">
                            <textarea name="texto" class="form-control" rows="3" placeholder="Deixe aqui suas observações sobre o mês, pedidos, etc."><?= htmlspecialchars($anotacao); ?></textarea>
                        </div>
                        <button type="submit" name="anotacao" class="btn btn-secondary w-100 fw-bold">Salvar Anotação</button>
                    </form>
                </div>
             </div>
        </div>

        <div class="card mt-6 card-bg p-4 rounded shadow-lg">
            <h2 class="font-bold text-2xl mb-4 text-gray-800">📅 Histórico de Batidas de Ponto - Este Mês</h2>
            <div class="table-responsive">
                <table class="table table-bordered align-middle text-center table-hover bg-white">
                    <thead class="bg-gray-200">
                        <tr>
                            <th>Data</th>
                            <th>Entrada</th>
                            <th>Saída Intervalo</th>
                            <th>Volta Intervalo</th>
                            <th>Saída</th>
                            <th>Horas Extras</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php 
                        // Cria uma lista de todos os dias com registros (batidas, folgas, faltas)
                        $dias_do_mes = [];
                        foreach ($pontos_mes as $ponto) {
                            $dia_registro = substr($ponto['data_hora'], 0, 10);
                            $dias_do_mes[$dia_registro] = true;
                        }
                        $dias_do_mes = array_keys($dias_do_mes);
                        sort($dias_do_mes); // Ordena cronologicamente
                        
                        $dias_exibidos = [];
                        foreach ($dias_do_mes as $dia) {
                            if (isset($dias_exibidos[$dia])) continue;

                            $tipo_evento = $dias_folga_cont[$dia] ?? null; // Pega o tipo se for folga/falta
                            $is_folga_falta = ($tipo_evento === 'folga' || $tipo_evento === 'falta');

                            if ($is_folga_falta) {
                                echo '<tr>';
                                echo '<td class="fw-bold bg-light">'.date('d/m/Y', strtotime($dia)).'</td>';
                                $badge_class = ($tipo_evento === 'falta') ? 'bg-danger text-white' : 'bg-success text-white';
                                echo '<td colspan="5" class="'.$badge_class.' fw-bold">'.($tipo_evento === 'falta' ? 'FALTA Registrada' : 'FOLGA/ATESTADO Registrado').'</td>';
                                echo '</tr>';
                            } else if (isset($batidas_por_dia[$dia])) {
                                $batidas = $batidas_por_dia[$dia];
                                echo '<tr>';
                                echo '<td class="fw-bold">'.date('d/m/Y', strtotime($dia)).'</td>';
                                
                                foreach (['entrada', 'saida_intervalo', 'volta_intervalo', 'saida_fim'] as $tipo):
                                    echo '<td class="ajuste-td">';
                                    if ($batidas[$tipo]): ?>
                                        <?= date('H:i', strtotime($batidas[$tipo])) ?>
                                        <button type="button" class="btn btn-link ajuste-btn p-0 text-primary fw-bold" id="ajuste-btn-<?= $batidas['ids'][$tipo] ?>" onclick="toggleAjusteForm('<?= $batidas['ids'][$tipo] ?>')">&#9998;</button>
                                        
                                        <form method="post" class="ajuste-form" id="ajuste-form-<?= $batidas['ids'][$tipo] ?>">
                                            <h6 class="fw-bold mb-2">Ajustar:</h6>
                                            <input type="hidden" name="id_ponto" value="<?= $batidas['ids'][$tipo] ?>">
                                            <input type="datetime-local" name="nova_data_hora" value="<?= date('Y-m-d\TH:i', strtotime($batidas[$tipo])) ?>" class="form-control mb-2">
                                            <div class="d-flex gap-1 w-100">
                                                <button type="submit" name="ajustar_batida" class="btn btn-sm btn-success flex-grow-1">Salvar</button>
                                                <button type="button" class="btn btn-sm btn-secondary" onclick="toggleAjusteForm('<?= $batidas['ids'][$tipo] ?>')">Cancelar</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-secondary">-</span>
                                    <?php endif;
                                    echo '</td>';
                                endforeach;
                                
                                echo '<td>';
                                $he = isset($horas_extras_por_dia[$dia]) ? $horas_extras_por_dia[$dia] : 0;
                                if ($he > 0) {
                                    echo '<span class="text-danger fw-bold">+'.number_format($he, 2, ",", ".").'h</span>';
                                } else {
                                    echo '<span class="text-secondary">-</span>';
                                }
                                echo '</td>';
                                echo '</tr>';
                            }
                            $dias_exibidos[$dia] = true;
                        }
                    ?>
                    </tbody>
                </table>
            </div>
            <p class="text-muted mt-2">Total de Horas Extras no mês: <span class="fw-bold text-primary"><?= number_format($total_horas_extras, 2, ',', '.') ?>h</span></p>
            <p class="text-muted mt-2">Total de Horas Trabalhadas (sem HE): <span class="fw-bold text-primary"><?= number_format($horas_trabalhadas_geral - $total_horas_extras, 2, ',', '.') ?>h</span></p>
        </div>
    </div>
</body>
</html>