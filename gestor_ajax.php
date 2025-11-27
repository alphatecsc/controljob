<?php
session_start();
require_once 'conexao.php';

// ----------------------------------------------------
// 2. LÓGICA DE PROTEÇÃO: Acesso apenas para Gestores
// ----------------------------------------------------
if (!isset($_SESSION['id_funcionario'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado. Sessão inválida.']);
    exit;
}
$id_gestor = $_SESSION['id_funcionario'];
$stmt = $pdo->prepare('SELECT nivel_acesso FROM funcionarios WHERE id = ?');
$stmt->execute([$id_gestor]);
$gestor_data = $stmt->fetch();

if (!$gestor_data || ($gestor_data['nivel_acesso'] ?? 0) != 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acesso negado. Nível de permissão insuficiente.']);
    exit;
}

// ----------------------------------------------------
// 3. FUNÇÃO DE LOG
// ----------------------------------------------------
function registrar_log($pdo, $id_gestor, $acao, $detalhes = null) {
    try {
        $stmt = $pdo->prepare('INSERT INTO logs_gestor (id_gestor, acao, detalhes) VALUES (?, ?, ?)');
        $stmt->execute([$id_gestor, $acao, $detalhes]);
    } catch (PDOException $e) {
        error_log("Erro ao registrar log: " . $e->getMessage());
    }
}

$action = $_REQUEST['action'] ?? null;
if (!in_array($action, ['list_funcionarios', 'form_edit_func', 'list_pontos', 'list_logs'])) {
    header('Content-Type: application/json');
}

$response = ['success' => false, 'message' => 'Ação desconhecida.'];

// ----------------------------------------------------
// AÇÕES DO GESTOR
// ----------------------------------------------------

switch ($action) {
    
    // ================================================================
    // AÇÃO: list_funcionarios (Retorna a tabela de funcionários para AJAX)
    // ================================================================
    case 'list_funcionarios':
        $stmt = $pdo->query('SELECT id, nome_funcionario, nome_empresa, salario_clt, nivel_acesso FROM funcionarios ORDER BY id');
        $funcionarios = $stmt->fetchAll();
        
        // Retorna HTML
        ob_start();
        ?>
        <div class="card card-bg p-4 rounded shadow-lg">
            <h2 class="text-2xl font-bold mb-4 text-gray-800">Lista de Funcionários Cadastrados</h2>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead class="bg-indigo-600 text-white">
                        <tr>
                            <th>ID</th>
                            <th>Nome</th>
                            <th>Empresa</th>
                            <th>Salário CLT</th>
                            <th>Nível</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($funcionarios as $func): ?>
                        <tr>
                            <td><?= htmlspecialchars($func['id'] ?? '') ?></td>
                            <td class="fw-bold"><?= htmlspecialchars($func['nome_funcionario'] ?? '') ?></td>
                            <td><?= htmlspecialchars($func['nome_empresa'] ?? 'N/D') ?></td> 
                            <td>R$ <?= number_format($func['salario_clt'] ?? 0, 2, ',', '.') ?></td>
                            <td>
                                <span class="badge <?= ($func['nivel_acesso'] ?? 0) == 1 ? 'bg-danger' : 'bg-success' ?>">
                                    <?= ($func['nivel_acesso'] ?? 0) == 1 ? 'Gestor' : 'Funcionário' ?>
                                </span>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-primary open-modal-edit me-1" data-id="<?= htmlspecialchars($func['id'] ?? '') ?>">Editar</button>
                                <button type="button" class="btn btn-sm btn-info open-modal-ponto me-1" data-id="<?= htmlspecialchars($func['id'] ?? '') ?>" data-nome="<?= htmlspecialchars($func['nome_funcionario'] ?? 'Desconhecido') ?>">Ponto/Descontos</button> 
                                <button type="button" class="btn btn-sm btn-danger btn-delete-func" data-id="<?= htmlspecialchars($func['id'] ?? '') ?>" data-nome="<?= htmlspecialchars($func['nome_funcionario'] ?? 'Desconhecido') ?>">Deletar</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
        echo ob_get_clean();
        exit;

    // ================================================================
    // AÇÃO: form_edit_func (Retorna o formulário de edição)
    // ================================================================
    case 'form_edit_func':
        $id = $_GET['id'] ?? null;
        if (!$id) {
            echo '<div class="alert alert-danger">ID não fornecido.</div>';
            exit;
        }
        $stmt = $pdo->prepare('SELECT * FROM funcionarios WHERE id = ?');
        $stmt->execute([$id]);
        $func = $stmt->fetch();
        
        if (!$func) {
            echo '<div class="alert alert-danger">Funcionário não encontrado.</div>';
            exit;
        }
        
        // Retorna HTML com o formulário de edição
        ob_start();
        ?>
        <form class="ajax-form" method="post" action="gestor_ajax.php">
            <input type="hidden" name="action" value="update_funcionario">
            <input type="hidden" name="id" value="<?= htmlspecialchars($func['id'] ?? '') ?>">
            
            <h6 class="fw-bold text-lg mb-3">Dados Principais</h6>
            <div class="row">
                <div class="col-md-8 mb-3">
                    <label class="form-label">Nome</label>
                    <input type="text" name="nome_funcionario" class="form-control" value="<?= htmlspecialchars($func['nome_funcionario'] ?? '') ?>" required>
                </div>
                <div class="col-md-4 mb-3">
                    <label class="form-label">Nível de Acesso</label>
                    <select name="nivel_acesso" class="form-select">
                        <option value="0" <?= ($func['nivel_acesso'] ?? 0) == 0 ? 'selected' : '' ?>>Funcionário</option>
                        <option value="1" <?= ($func['nivel_acesso'] ?? 0) == 1 ? 'selected' : '' ?>>Gestor</option>
                    </select>
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Salário CLT (R$)</label>
                <input type="number" name="salario_clt" step="0.01" class="form-control" value="<?= htmlspecialchars($func['salario_clt'] ?? '0.00') ?>" required>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Jornada Diária (Horas)</label>
                <input type="number" name="jornada_horas_dia" **step="0.01"** class="form-control" value="<?= htmlspecialchars($func['jornada_horas_dia'] ?? '8.00') ?>" required>
            </div>
            
            <button type="submit" class="btn btn-success w-100 mt-3">Salvar Alterações</button>
        </form>
        <?php
        echo ob_get_clean();
        exit;

    // ================================================================
    // AÇÃO: update_funcionario (Processa a atualização)
    // ================================================================
    case 'update_funcionario':
        $id = $_POST['id'] ?? null;
        if (!$id) break;

        $salario_clt = (float)($_POST['salario_clt'] ?? 0.00);
        $jornada_horas_dia = (float)($_POST['jornada_horas_dia'] ?? 8.00);
        $nivel_acesso = (int)($_POST['nivel_acesso'] ?? 0);

        // Recupera os dados antigos para o log
        $stmt = $pdo->prepare('SELECT nome_funcionario, salario_clt, nivel_acesso FROM funcionarios WHERE id = ?');
        $stmt->execute([$id]);
        $old_data = $stmt->fetch();
        
        $sql = 'UPDATE funcionarios SET nome_funcionario = ?, salario_clt = ?, jornada_horas_dia = ?, nivel_acesso = ? WHERE id = ?';
        $stmt = $pdo->prepare($sql);
        $success = $stmt->execute([
            $_POST['nome_funcionario'],
            $salario_clt,
            $jornada_horas_dia,
            $nivel_acesso,
            $id
        ]);

        if ($success) {
            $response = ['success' => true, 'message' => 'Funcionário #' . $id . ' atualizado com sucesso.'];
            
            // Log detalhado
            $log_details = "Funcionario #{$id} - Nome: " . ($old_data['nome_funcionario'] ?? 'NULL') . " -> {$_POST['nome_funcionario']} | Salário: " . ($old_data['salario_clt'] ?? 'NULL') . " -> {$salario_clt} | Nível: " . ($old_data['nivel_acesso'] ?? 'NULL') . " -> {$nivel_acesso}";
            registrar_log($pdo, $id_gestor, 'Atualização de Cadastro', $log_details);

        } else {
            $response = ['success' => false, 'message' => 'Erro ao atualizar funcionário.'];
        }
        break;

    // ================================================================
    // AÇÃO: delete_funcionario (Processa a exclusão)
    // ================================================================
    case 'delete_funcionario':
        $id = $_POST['id_funcionario'] ?? null;
        if (!$id) break;

        // Proteção contra exclusão do próprio gestor
        if ($id == $id_gestor) {
             $response = ['success' => false, 'message' => 'Você não pode deletar sua própria conta de gestor!'];
             break;
        }

        // Recuperar nome para o log
        $stmt = $pdo->prepare('SELECT nome_funcionario FROM funcionarios WHERE id = ?');
        $stmt->execute([$id]);
        $nome = $stmt->fetchColumn();

        try {
            // DELETA ANTES: logs, pontos e anotações para evitar erro de FOREIGN KEY
            $pdo->prepare('DELETE FROM logs_gestor WHERE id_gestor = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM pontos WHERE id_funcionario = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM anotacoes WHERE id_funcionario = ?')->execute([$id]);
            
            $stmt = $pdo->prepare('DELETE FROM funcionarios WHERE id = ?');
            $success = $stmt->execute([$id]);

            if ($success) {
                $response = ['success' => true, 'message' => "Funcionário '" . ($nome ?? 'Desconhecido') . "' (ID #{$id}) e seus dados foram deletados."];
                registrar_log($pdo, $id_gestor, 'Deleção de Funcionário', "ID #{$id} (" . ($nome ?? 'Desconhecido') . ") deletado.");
            } else {
                $response = ['success' => false, 'message' => 'Erro ao deletar funcionário.'];
            }
        } catch (PDOException $e) {
            $response = ['success' => false, 'message' => 'Erro no BD: ' . $e->getMessage()];
        }
        break;
        
    // ================================================================
    // AÇÃO: list_pontos (Retorna a lista de pontos e descontos para gestão)
    // ================================================================
    case 'list_pontos':
        $id = $_GET['id'] ?? null;
        if (!$id) {
            echo '<div class="alert alert-danger">ID não fornecido.</div>';
            exit;
        }
        
        // Carrega pontos do funcionário
        $stmt_pontos = $pdo->prepare('SELECT id, tipo, data_hora FROM pontos WHERE id_funcionario = ? AND MONTH(data_hora) = MONTH(CURDATE()) AND YEAR(data_hora) = YEAR(CURDATE()) ORDER BY data_hora DESC');
        $stmt_pontos->execute([$id]);
        $pontos = $stmt_pontos->fetchAll();
        
        // Carrega dados de desconto
        // **Este SELECT pressupõe que as colunas 'outros_descontos_fixos', 'vale_alimentacao_valor' e 'vale_alimentacao_desc_perc' existem na sua tabela 'funcionarios'.**
        $stmt_desc = $pdo->prepare('SELECT outros_descontos_fixos, vale_alimentacao_valor, vale_alimentacao_desc_perc FROM funcionarios WHERE id = ?');
        $stmt_desc->execute([$id]);
        $desc = $stmt_desc->fetch();

        // Retorna HTML para gerenciar pontos e descontos
        ob_start();
        ?>
        <h6 class="fw-bold text-lg mb-3">Gerenciar Descontos Fixos e Benefícios</h6>
        <form class="ajax-form bg-light p-3 rounded mb-4" method="post" action="gestor_ajax.php">
            <input type="hidden" name="action" value="update_descontos">
            <input type="hidden" name="id" value="<?= htmlspecialchars($id ?? '') ?>">
            
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Outros Descontos Fixos (R$)</label>
                    <input type="number" name="outros_descontos_fixos" step="0.01" class="form-control" value="<?= htmlspecialchars($desc['outros_descontos_fixos'] ?? '0.00') ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <label class="form-label">Valor VA/VR (R$)</label>
                    <input type="number" name="vale_alimentacao_valor" step="0.01" class="form-control" value="<?= htmlspecialchars($desc['vale_alimentacao_valor'] ?? '0.00') ?>">
                </div>
            </div>
            <div class="mb-3">
                <label class="form-label">Desconto VA/VR (%)</label>
                <input type="number" name="vale_alimentacao_desc_perc" step="0.01" min="0" max="20" class="form-control" value="<?= htmlspecialchars($desc['vale_alimentacao_desc_perc'] ?? '0.00') ?>">
            </div>
            <button type="submit" class="btn btn-primary w-100">Atualizar Descontos</button>
        </form>
        
        <h6 class="fw-bold text-lg mb-3 mt-5">Pontos do Mês (Últimas 15 Batidas)</h6>
        <div class="table-responsive">
            <table class="table table-sm table-striped">
                <thead>
                    <tr class="table-secondary">
                        <th>Tipo</th>
                        <th>Data/Hora</th>
                        <th>Ação</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pontos)): ?>
                        <tr><td colspan="3" class="text-center">Nenhuma batida registrada este mês.</td></tr>
                    <?php else: ?>
                        <?php foreach (array_slice($pontos, 0, 15) as $ponto): 
                            $badge_class = 'bg-secondary';
                            if (in_array($ponto['tipo'], ['entrada', 'volta_intervalo'])) $badge_class = 'bg-success';
                            if (in_array($ponto['tipo'], ['saida_fim', 'saida_intervalo'])) $badge_class = 'bg-warning text-dark';
                            if ($ponto['tipo'] == 'falta') $badge_class = 'bg-danger';
                            if ($ponto['tipo'] == 'folga') $badge_class = 'bg-info';
                            
                            $ponto_tipo_label = [
                                'entrada' => 'Início', 'saida_intervalo' => 'Saída Int.', 
                                'volta_intervalo' => 'Volta Int.', 'saida_fim' => 'Fim', 
                                'falta' => 'FALTA', 'folga' => 'FOLGA'
                            ][$ponto['tipo'] ?? ''] ?? $ponto['tipo'];
                            ?>
                            <tr>
                                <td><span class="badge <?= $badge_class ?>"><?= $ponto_tipo_label ?></span></td>
                                <td><?= date('d/m/Y H:i', strtotime($ponto['data_hora'] ?? '')) ?></td>
                                <td>
                                    <form class="ajax-form d-inline" method="post" action="gestor_ajax.php" onsubmit="return confirm('Deseja realmente DELETAR esta batida?');">
                                        <input type="hidden" name="action" value="delete_ponto">
                                        <input type="hidden" name="id_funcionario" value="<?= htmlspecialchars($id ?? '') ?>">
                                        <input type="hidden" name="id_ponto" value="<?= htmlspecialchars($ponto['id'] ?? '') ?>">
                                        <button type="submit" class="btn btn-sm btn-danger py-0 px-2">X</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <p class="text-muted small">Para adicionar uma batida, use a função de 'Adicionar Batida Esquecida' no Dashboard do funcionário ou peça que ele registre.</p>

        <?php
        echo ob_get_clean();
        exit;
    
    // ================================================================
    // AÇÃO: update_descontos (Processa atualização de descontos)
    // ================================================================
    case 'update_descontos':
        $id = $_POST['id'] ?? null;
        if (!$id) break;
        
        $outros_descontos_fixos = (float)($_POST['outros_descontos_fixos'] ?? 0.00);
        $vale_alimentacao_valor = (float)($_POST['vale_alimentacao_valor'] ?? 0.00);
        $vale_alimentacao_desc_perc = (float)($_POST['vale_alimentacao_desc_perc'] ?? 0.00);
        
        // Recupera os dados antigos para o log
        $stmt = $pdo->prepare('SELECT outros_descontos_fixos, vale_alimentacao_valor, vale_alimentacao_desc_perc FROM funcionarios WHERE id = ?');
        $stmt->execute([$id]);
        $old_data = $stmt->fetch();
        
        $sql = 'UPDATE funcionarios SET outros_descontos_fixos = ?, vale_alimentacao_valor = ?, vale_alimentacao_desc_perc = ? WHERE id = ?';
        $stmt = $pdo->prepare($sql);
        $success = $stmt->execute([
            $outros_descontos_fixos,
            $vale_alimentacao_valor,
            $vale_alimentacao_desc_perc,
            $id
        ]);

        if ($success) {
            $response = ['success' => true, 'message' => 'Descontos do funcionário #' . $id . ' atualizados com sucesso.'];
            
            // Log detalhado
            $log_details = "Funcionario #{$id} - Descontos Fixos: " . ($old_data['outros_descontos_fixos'] ?? 'NULL') . " -> {$outros_descontos_fixos} | VA/VR Valor: " . ($old_data['vale_alimentacao_valor'] ?? 'NULL') . " -> {$vale_alimentacao_valor} | VA/VR Desc (%): " . ($old_data['vale_alimentacao_desc_perc'] ?? 'NULL') . " -> {$vale_alimentacao_desc_perc}";
            registrar_log($pdo, $id_gestor, 'Atualização de Descontos', $log_details);

        } else {
            $response = ['success' => false, 'message' => 'Erro ao atualizar descontos.'];
        }
        break;

    // ================================================================
    // AÇÃO: delete_ponto (Processa a exclusão de uma batida de ponto)
    // ================================================================
    case 'delete_ponto':
        $id_ponto = $_POST['id_ponto'] ?? null;
        $id_func = $_POST['id_funcionario'] ?? null;
        if (!$id_ponto || !$id_func) break;
        
        // Recupera dados do ponto para o log
        $stmt_ponto = $pdo->prepare('SELECT tipo, data_hora FROM pontos WHERE id = ?');
        $stmt_ponto->execute([$id_ponto]);
        $ponto_data = $stmt_ponto->fetch();
        
        $stmt = $pdo->prepare('DELETE FROM pontos WHERE id = ? AND id_funcionario = ?');
        $success = $stmt->execute([$id_ponto, $id_func]);

        if ($success) {
            $response = ['success' => true, 'message' => 'Batida de ponto deletada com sucesso.'];
            $log_details = "ID Ponto #{$id_ponto} (Func #{$id_func}) | Tipo: " . ($ponto_data['tipo'] ?? 'NULL') . " | Data: " . ($ponto_data['data_hora'] ?? 'NULL');
            registrar_log($pdo, $id_gestor, 'Deleção de Batida de Ponto', $log_details);
        } else {
            $response = ['success' => false, 'message' => 'Erro ao deletar batida.'];
        }
        break;
        
    // ================================================================
    // AÇÃO: list_logs (Retorna a tabela de logs)
    // ================================================================
    case 'list_logs':
        $stmt = $pdo->query('
            SELECT 
                l.data_hora, 
                l.acao, 
                l.detalhes, 
                f.nome_funcionario 
            FROM logs_gestor l
            JOIN funcionarios f ON l.id_gestor = f.id
            ORDER BY l.data_hora DESC 
            LIMIT 10
        ');
        $logs = $stmt->fetchAll();
        
        // Retorna HTML
        ob_start();
        ?>
        <div class="table-responsive">
            <table class="table table-sm table-striped table-bordered">
                <thead>
                    <tr class="table-dark">
                        <th>Hora</th>
                        <th>Gestor</th>
                        <th>Ação Principal</th>
                        <th>Detalhes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="4" class="text-center text-muted">Nenhum registro de log encontrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= date('d/m H:i:s', strtotime($log['data_hora'] ?? '')) ?></td>
                            <td class="fw-bold"><?= htmlspecialchars($log['nome_funcionario'] ?? 'Desconhecido') ?></td>
                            <td><?= htmlspecialchars($log['acao'] ?? '') ?></td>
                            <td class="text-sm text-wrap" style="max-width: 300px;"><?= htmlspecialchars($log['detalhes'] ?? '') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        echo ob_get_clean();
        exit;
}

// Retorno padrão (JSON) para as ações de POST/UPDATE/DELETE
if (!in_array($action, ['list_funcionarios', 'form_edit_func', 'list_pontos', 'list_logs'])) {
    echo json_encode($response);
}
?>