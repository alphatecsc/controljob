<?php
session_start();
if (isset($_SESSION['id_funcionario'])) {
    header('Location: dashboard.php');
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'conexao.php';
    $email = $_POST['email'];
    $senha = $_POST['senha'];
    $stmt = $pdo->prepare('SELECT id, senha FROM funcionarios WHERE email = ?');
    $stmt->execute([$email]);
    $funcionario = $stmt->fetch();
    if ($funcionario && password_verify($senha, $funcionario['senha'])) {
        $_SESSION['id_funcionario'] = $funcionario['id'];
        header('Location: dashboard.php');
        exit;
    } else {
        $message = 'E-mail ou senha incorretos!';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="UTF-8">
  <title>Login - Sistema de Ponto</title>
  <link href="https://cdn.jsdelivr.net/npm/tailwindcss@2.2.19/dist/tailwind.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100 flex items-center justify-center min-h-screen">
    <form method="post" class="bg-white p-8 rounded shadow-md w-80 space-y-5">
        <h1 class="text-2xl font-bold mb-4">Acesso Funcionário</h1>
        <?php if ($message): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <input type="email" name="email" placeholder="E-mail" required class="form-control">
        <input type="password" name="senha" placeholder="Senha" required class="form-control">
        <button type="submit" class="w-full mt-3 btn btn-primary">Entrar</button>
    </form>
</body>
</html>
