<?php
// --- LINHAS PARA DEBUG (REMOVER EM PRODUÇÃO) ---
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);
// --- FIM DEBUG ---

session_start();
require_once 'conexao.php';

// ----------------------------------------------------
// 2. LÓGICA DE PROTEÇÃO: Acesso apenas para Gestores
// ----------------------------------------------------
if (!isset($_SESSION['id_funcionario'])) {
    header('Location: login.php');
    exit;
}

$id_gestor = $_SESSION['id_funcionario'];
$stmt = $pdo->prepare('SELECT nivel_acesso FROM funcionarios WHERE id = ?');
$stmt->execute([$id_gestor]);
$gestor_data = $stmt->fetch();

if (!$gestor_data || $gestor_data['nivel_acesso'] != 1) {
    // Redireciona se não for gestor
    header('Location: dashboard.php'); 
    exit;
}

// ----------------------------------------------------
// FUNÇÃO DE LOG (Embutida no gestor.php para simplificar)
// ----------------------------------------------------
function registrar_log($pdo, $id_gestor, $acao, $detalhes = null) {
    try {
        $stmt = $pdo->prepare('INSERT INTO logs_gestor (id_gestor, acao, detalhes) VALUES (?, ?, ?)');
        $stmt->execute([$id_gestor, $acao, $detalhes]);
    } catch (PDOException $e) {
        // Ignora erros de log para não quebrar a aplicação, mas registra para debug
        error_log("Erro ao registrar log: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Área do Gestor - Controle</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .bg-custom-gray { background-color: #f0f4f8; }
        .card-bg { background-color: #ffffff; }
    </style>
</head>
<body class="bg-custom-gray min-h-screen p-4">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-5 pb-3 border-bottom">
            <h1 class="text-4xl font-extrabold text-indigo-700">⚙️ Painel do Gestor</h1>
            <div>
                <a href="dashboard.php" class="btn btn-outline-primary btn-lg me-2 shadow-sm">Meu Ponto</a>
                <a href="logout.php" class="btn btn-danger btn-lg shadow-sm">🚪 Sair</a>
            </div>
        </div>
        
        <div id="content-area">
             <div class="alert alert-info text-center">Carregando lista de funcionários...</div>
        </div>
        
        <div class="modal fade" id="mainModal" tabindex="-1" aria-labelledby="mainModalLabel" aria-hidden="true">
          <div class="modal-dialog modal-lg">
            <div class="modal-content">
              <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="mainModalLabel">Detalhes da Ação</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>
              <div class="modal-body" id="modal-body-content">
                </div>
            </div>
          </div>
        </div>
        
        <div class="mt-5 pt-3 border-top">
            <h2 class="text-2xl font-bold mb-3 text-gray-700">📝 Logs de Ações do Gestor</h2>
            <div id="logs-content" class="card-bg p-4 rounded shadow-md">
                </div>
        </div>
        
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // 1. Função para carregar a lista de funcionários
            function loadFuncionarioList() {
                $('#content-area').html('<div class="alert alert-info text-center">Carregando...</div>');
                $.get('gestor_ajax.php?action=list_funcionarios', function(data) {
                    $('#content-area').html(data);
                }).fail(function() {
                    $('#content-area').html('<div class="alert alert-danger">Erro ao carregar a lista de funcionários.</div>');
                });
            }

            // 2. Função para carregar os logs
            function loadLogs() {
                 $.get('gestor_ajax.php?action=list_logs', function(data) {
                    $('#logs-content').html(data);
                }).fail(function() {
                    $('#logs-content').html('<div class="alert alert-danger">Erro ao carregar os logs.</div>');
                });
            }

            // Carrega tudo ao iniciar
            loadFuncionarioList();
            loadLogs();

            // 3. Funções para Modais (Adicionar/Editar/Pontos) - Usando Event Delegation
            $(document).on('click', '.open-modal-edit', function() {
                const id = $(this).data('id');
                $('#mainModalLabel').text('✏️ Editar Funcionário #' + id);
                $.get('gestor_ajax.php?action=form_edit_func&id=' + id, function(data) {
                    $('#modal-body-content').html(data);
                    new bootstrap.Modal(document.getElementById('mainModal')).show();
                });
            });

            $(document).on('click', '.open-modal-ponto', function() {
                const id = $(this).data('id');
                const nome = $(this).data('nome');
                $('#mainModalLabel').text('⏱️ Gerenciar Pontos de ' + nome);
                $.get('gestor_ajax.php?action=list_pontos&id=' + id, function(data) {
                    $('#modal-body-content').html(data);
                    new bootstrap.Modal(document.getElementById('mainModal')).show();
                });
            });

            // 4. Lidar com Submissão de Formulários (Deletar, Editar, Ponto)
            $(document).on('submit', '.ajax-form', function(e) {
                e.preventDefault();
                const form = $(this);

                $.ajax({
                    type: "POST",
                    url: 'gestor_ajax.php',
                    data: form.serialize(),
                    success: function(response) {
                        alert(response.message);
                        if (response.success) {
                            loadFuncionarioList(); // Recarrega a lista
                            loadLogs(); // Recarrega os logs
                            $('#mainModal').modal('hide');
                        }
                    },
                    dataType: 'json'
                }).fail(function() {
                    alert('Erro de comunicação com o servidor.');
                });
            });
            
            // 5. Confirmação de Deleção
            $(document).on('click', '.btn-delete-func', function(e) {
                e.preventDefault();
                const id = $(this).data('id');
                const nome = $(this).data('nome');
                if (confirm('Tem certeza que deseja DELETAR o funcionário ' + nome + ' (ID: ' + id + ')? Esta ação é irreversível.')) {
                    $.ajax({
                        type: "POST",
                        url: 'gestor_ajax.php',
                        data: {
                            action: 'delete_funcionario',
                            id_funcionario: id
                        },
                        success: function(response) {
                            alert(response.message);
                            if (response.success) {
                                loadFuncionarioList();
                                loadLogs();
                            }
                        },
                        dataType: 'json'
                    }).fail(function() {
                        alert('Erro de comunicação com o servidor.');
                    });
                }
            });
        });
    </script>
</body>
</html>