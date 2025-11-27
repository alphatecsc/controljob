<?php
session_start();
require_once 'conexao.php';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Campos do formulário
    $nome_funcionario = $_POST['nome_funcionario'] ?? '';
    $nome_empresa = $_POST['nome_empresa'] ?? '';
    $email = $_POST['email'] ?? '';
    $salario_clt = (float)($_POST['salario_clt'] ?? 0.00);
    $senha = password_hash($_POST['senha'] ?? '', PASSWORD_DEFAULT);
    
    // Novos campos
    $jornada_horas_dia = (float)($_POST['jornada_horas_dia'] ?? 8.00);
    $outros_descontos_fixos = (float)($_POST['outros_descontos_fixos'] ?? 0.00);
    $vale_transporte_sim_nao = isset($_POST['vale_transporte_sim_nao']) ? 1 : 0;
    $vale_alimentacao_valor = (float)($_POST['vale_alimentacao_valor'] ?? 0.00);
    $vale_alimentacao_desc_perc = (float)($_POST['vale_alimentacao_desc_perc'] ?? 0.00); // Max 20%
    $nivel_acesso = 0; // Padrão: Funcionário

    // Validação básica do percentual de VA
    if ($vale_alimentacao_desc_perc > 20) {
        $message = 'O percentual de desconto do Vale Alimentação/Refeição não pode exceder 20% do valor do benefício.';
    } else {
        // Verifica se o email já está cadastrado
        $stmt = $pdo->prepare('SELECT id FROM funcionarios WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $message = 'E-mail já cadastrado. Tente outro e-mail.';
        } else {
            try {
                // Query ajustada para incluir todos os novos campos, incluindo nivel_acesso
                $sql = 'INSERT INTO funcionarios (
                    nome_funcionario, nome_empresa, email, salario_clt, senha, 
                    jornada_horas_dia, outros_descontos_fixos, vale_transporte_sim_nao, vale_alimentacao_valor, vale_alimentacao_desc_perc, nivel_acesso
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                
                $stmt = $pdo->prepare($sql);
                
                $stmt->execute([
                    $nome_funcionario, 
                    $nome_empresa, 
                    $email, 
                    $salario_clt, 
                    $senha,
                    $jornada_horas_dia,
                    $outros_descontos_fixos,
                    $vale_transporte_sim_nao,
                    $vale_alimentacao_valor,
                    $vale_alimentacao_desc_perc,
                    $nivel_acesso
                ]);
                
                $message = 'Funcionário cadastrado com sucesso! Você já pode fazer login.';

            } catch (PDOException $e) {
                // Mensagem de erro mais clara em caso de falha no banco de dados
                $message = 'Erro ao cadastrar. Verifique a estrutura da tabela funcionarios (colunas em falta). Detalhe: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Cadastrar Funcionário</title>
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .form-container {
            background-color: #ffffff;
            border-radius: 1rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        .bg-custom-gray { 
            background-color: #f0f4f8; /* Fundo suave */
        }
        .form-control:focus {
            border-color: #4f46e5; /* Cor primária no foco */
            box-shadow: 0 0 0 0.25rem rgba(79, 70, 229, 0.25);
        }
        .text-primary-custom {
            color: #4f46e5;
        }
    </style>
</head>
<body class="bg-custom-gray flex items-center justify-center min-h-screen p-4">
    <form method="post" class="form-container p-6 w-full max-w-2xl lg:p-10">
        <h1 class="text-3xl font-bold mb-4 text-center text-primary-custom">✍️ Cadastro de Novo Funcionário</h1>
        <p class="text-center text-gray-500 mb-5">Preencha os campos abaixo para criar a conta e configurar os dados salariais.</p>
        
        <?php if ($message): ?>
          <div class="alert <?= strpos($message, 'sucesso') !== false ? 'alert-success' : 'alert-warning' ?>"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <hr class="my-5 border-gray-300">
        <h5 class="fw-bold mb-3 text-secondary text-lg">1. Dados Pessoais e Acesso</h5>

        <div class="row">
            <div class="col-md-12 mb-3">
                <label for="nome_funcionario" class="form-label fw-medium">Nome Completo</label>
                <input type="text" name="nome_funcionario" required class="form-control" autocomplete="name" placeholder="Ex: Maria da Silva">
            </div>
            <div class="col-md-6 mb-3">
                <label for="nome_empresa" class="form-label fw-medium">Nome da Empresa</label>
                <input type="text" name="nome_empresa" required class="form-control" autocomplete="organization" placeholder="Ex: Tech Solutions Ltda">
            </div>
            <div class="col-md-6 mb-3">
                <label for="email" class="form-label fw-medium">E-mail (Login)</label>
                <input type="email" name="email" required class="form-control" autocomplete="email" placeholder="seu.email@exemplo.com">
            </div>
            <div class="col-md-6 mb-3">
                <label for="senha" class="form-label fw-medium">Senha</label>
                <input type="password" name="senha" required class="form-control" autocomplete="new-password" placeholder="Mínimo 6 caracteres">
            </div>
        </div>

        <hr class="my-5 border-gray-300">
        <h5 class="fw-bold mb-3 text-secondary text-lg">2. Dados CLT e Jornada</h5>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="salario_clt" class="form-label fw-medium">Salário Registrado em Carteira (R$)</label>
                <input type="number" name="salario_clt" step="0.01" min="0" required class="form-control" placeholder="3500.00">
                <small class="text-muted">A base para o cálculo de INSS, IRRF e VT.</small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="jornada_horas_dia" class="form-label fw-medium">Jornada Diária Padrão (Horas)</label>
                <input type="number" name="jornada_horas_dia" step="0.01" min="4" max="10" value="8.00" required class="form-control" placeholder="8.00">
                <small class="text-muted">Usado para calcular automaticamente as horas extras.</small>
            </div>
        </div>

        <hr class="my-5 border-gray-300">
        <h5 class="fw-bold mb-3 text-secondary text-lg">3. Configuração de Descontos</h5>

        <div class="row">
            <div class="col-md-12 mb-4">
                <div class="form-check form-switch p-0">
                    <label class="form-label fw-medium text-gray-700 me-3" for="vale_transporte_sim_nao">Recebe Vale Transporte?</label>
                    <input type="checkbox" role="switch" id="vale_transporte_sim_nao" name="vale_transporte_sim_nao" class="form-check-input mt-0 ms-0" checked style="transform: scale(1.5);">
                    <small class="text-muted d-block mt-2">Se marcado, um desconto de 6% do salário (teto legal) será aplicado.</small>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="vale_alimentacao_valor" class="form-label fw-medium">Valor Total VA/VR Recebido (R$)</label>
                <input type="number" name="vale_alimentacao_valor" step="0.01" min="0" value="0.00" class="form-control" placeholder="500.00">
                <small class="text-muted">Valor bruto do benefício concedido.</small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="vale_alimentacao_desc_perc" class="form-label fw-medium">Desconto VA/VR (%)</label>
                <input type="number" name="vale_alimentacao_desc_perc" step="0.01" min="0" max="20" value="20.00" class="form-control" placeholder="Máx. 20%">
                <small class="text-danger">Atenção: O limite legal é **20%** do valor do benefício.</small>
            </div>
        </div>
        
        <div class="mb-5">
            <label for="outros_descontos_fixos" class="form-label fw-medium">Outros Descontos Fixos Mensais (R$)</label>
            <input type="number" name="outros_descontos_fixos" step="0.01" min="0" value="0.00" class="form-control" placeholder="150.00 (Convênio Médico, etc.)">
        </div>

        <button type="submit" class="btn btn-lg btn-success w-100 fw-bold shadow-lg">🚀 Finalizar Cadastro</button>
        <a href="login.php" class="mt-3 btn btn-lg btn-outline-secondary w-100 fw-bold">↩️ Já tenho cadastro. Ir para Login</a>
    </form>
</body>
</html>