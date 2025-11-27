CREATE TABLE funcionarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    clt VARCHAR(20) NOT NULL UNIQUE,
    salario_base DECIMAL(10,2) NOT NULL,
    senha VARCHAR(255) NOT NULL,
    data_admissao DATE NOT NULL,
    email VARCHAR(100) UNIQUE,
    cargo VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE pontos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_funcionario INT NOT NULL,
    tipo ENUM('entrada', 'saida_intervalo', 'volta_intervalo', 'saida_fim') NOT NULL,
    data_hora DATETIME NOT NULL,
    FOREIGN KEY (id_funcionario) REFERENCES funcionarios(id)
);

CREATE TABLE anotacoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_funcionario INT NOT NULL,
    texto TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (id_funcionario) REFERENCES funcionarios(id)
);
