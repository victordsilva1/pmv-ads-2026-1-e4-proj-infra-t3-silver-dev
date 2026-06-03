<?php

namespace Tests\System;

use PHPUnit\Framework\TestCase;

class TransactionSystemTest extends TestCase
{
    private string $baseUrl = 'http://127.0.0.1:8000/api';
    private ?string $token = null;
    private ?string $userId = null;
    private ?string $familyId = null;
    private ?string $accountId = null;
    private ?string $categoryId = null;
    private ?string $transactionId = null;

    private string $testEmail = 'teste_sistema@example.com';
    private string $testPassword = 'password123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureServerRunning();
    }

    private function ensureServerRunning(): void
    {
        $ch = curl_init("http://127.0.0.1:8000/");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 3);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 0) {
            $this->markTestSkipped('Backend não está rodando em http://127.0.0.1:8000');
        }
    }

    private function apiRequest(string $method, string $endpoint, ?array $data = null): array
    {
        $url = $this->baseUrl . $endpoint;
        $ch = curl_init($url);
        
        $headers = ['Accept: application/json'];
        if ($this->token) {
            $headers[] = 'Authorization: Bearer ' . $this->token;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            $headers[] = 'Content-Type: application/json';
        } elseif ($method === 'PUT') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            $headers[] = 'Content-Type: application/json';
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = json_decode($response, true);

        return [
            'code' => $httpCode,
            'body' => $decoded ?? ['raw' => $response],
        ];
    }

    // ========================
    // TESTS
    // ========================

    /** @test */
    public function test_01_registro_e_login(): array
    {
        // Tenta fazer login primeiro (caso já exista)
        $response = $this->apiRequest('POST', '/login', [
            'email' => $this->testEmail,
            'password' => $this->testPassword,
        ]);

        if ($response['code'] === 200) {
            $this->token = $response['body']['token'];
            $this->userId = $response['body']['user']['id'] ?? $response['body']['user']['id'];
            $this->familyId = $response['body']['user']['familyId'];
            echo "\n  Usuário já existia. Login OK.";
            return $response['body'];
        }

        // Registra novo usuário
        $response = $this->apiRequest('POST', '/register', [
            'name' => 'Teste Sistema',
            'email' => $this->testEmail,
            'password' => $this->testPassword,
        ]);

        $this->assertEquals(201, $response['code'], 'Registro deve retornar 201');
        $this->assertArrayHasKey('token', $response['body']);
        $this->assertArrayHasKey('user', $response['body']);

        $this->token = $response['body']['token'];
        $this->userId = $response['body']['user']['id'];
        $this->familyId = $response['body']['user']['familyId'];

        echo "\n  Novo usuário registrado. ID: {$this->userId}";
        return $response['body'];
    }

    /** @test */
    public function test_02_criar_conta(): void
    {
        $this->test_01_registro_e_login();

        $response = $this->apiRequest('POST', '/accounts', [
            'name' => 'Conta Corrente Teste',
            'type' => 'checking',
            'balance' => 1000.00,
        ]);

        $this->assertEquals(201, $response['code'], 'Criar conta deve retornar 201');
        $this->assertArrayHasKey('id', $response['body']);
        $this->accountId = $response['body']['id'];

        echo "\n  Conta criada. ID: {$this->accountId}, Saldo: R$ 1.000,00";
    }

    /** @test */
    public function test_03_criar_transacao_receita(): void
    {
        $this->test_02_criar_conta();
        $this->categoryId = $this->getCategoryId();

        $response = $this->apiRequest('POST', '/transactions', [
            'accountId' => $this->accountId,
            'categoryId' => $this->categoryId,
            'type' => 'income',
            'amount' => 500.00,
            'description' => 'Salário mensal',
            'date' => date('Y-m-d'),
        ]);

        $this->assertEquals(201, $response['code'], 'Criar transação deve retornar 201');
        $this->assertEquals('income', $response['body']['type']);
        $this->assertEquals(500.00, $response['body']['amount']);
        $this->transactionId = $response['body']['id'];

        echo "\n  Transação (receita) criada. ID: {$this->transactionId}, Valor: R$ 500,00";
    }

    /** @test */
    public function test_04_verificar_saldo_apos_receita(): void
    {
        $this->test_03_criar_transacao_receita();

        $response = $this->apiRequest('GET', "/accounts/{$this->accountId}");
        $this->assertEquals(200, $response['code']);

        $saldoEsperado = 1500.00; // 1000 + 500
        $this->assertEquals($saldoEsperado, $response['body']['balance']);

        echo "\n  Saldo após receita: R$ " . number_format($response['body']['balance'], 2, ',', '.') . " (esperado: R$ 1.500,00)";
    }

    /** @test */
    public function test_05_criar_transacao_despesa(): void
    {
        $this->test_04_verificar_saldo_apos_receita();

        $response = $this->apiRequest('POST', '/transactions', [
            'accountId' => $this->accountId,
            'categoryId' => $this->categoryId,
            'type' => 'expense',
            'amount' => 200.00,
            'description' => 'Conta de luz',
            'date' => date('Y-m-d'),
        ]);

        $this->assertEquals(201, $response['code']);
        $this->assertEquals('expense', $response['body']['type']);
        $this->assertEquals(200.00, $response['body']['amount']);

        echo "\n  Transação (despesa) criada. Valor: R$ 200,00";
    }

    /** @test */
    public function test_06_verificar_saldo_apos_despesa(): void
    {
        $this->test_05_criar_transacao_despesa();

        $response = $this->apiRequest('GET', "/accounts/{$this->accountId}");
        $this->assertEquals(200, $response['code']);

        $saldoEsperado = 1300.00; // 1500 - 200
        $this->assertEquals($saldoEsperado, $response['body']['balance']);

        echo "\n  Saldo após despesa: R$ " . number_format($response['body']['balance'], 2, ',', '.') . " (esperado: R$ 1.300,00)";
    }

    /** @test */
    public function test_07_listar_transacoes(): void
    {
        $this->test_06_verificar_saldo_apos_despesa();

        $response = $this->apiRequest('GET', '/transactions');
        $this->assertEquals(200, $response['code']);
        $this->assertArrayHasKey('data', $response['body']);

        echo "\n  Transações listadas: " . count($response['body']['data']);
    }

    /** @test */
    public function test_08_filtrar_transacoes_por_tipo(): void
    {
        $this->test_07_listar_transacoes();

        // Filtra apenas receitas
        $response = $this->apiRequest('GET', '/transactions?type=income');
        $this->assertEquals(200, $response['code']);

        foreach ($response['body']['data'] as $t) {
            $this->assertEquals('income', $t['type']);
        }

        echo "\n  Filtro por tipo (income): " . count($response['body']['data']) . " transações";

        // Filtra apenas despesas
        $response = $this->apiRequest('GET', '/transactions?type=expense');
        $this->assertEquals(200, $response['code']);

        foreach ($response['body']['data'] as $t) {
            $this->assertEquals('expense', $t['type']);
        }

        echo "\n  Filtro por tipo (expense): " . count($response['body']['data']) . " transações";
    }

    /** @test */
    public function test_09_exibir_transacao(): void
    {
        $this->test_08_filtrar_transacoes_por_tipo();

        $response = $this->apiRequest('GET', "/transactions/{$this->transactionId}");
        $this->assertEquals(200, $response['code']);
        $this->assertEquals($this->transactionId, $response['body']['id']);

        echo "\n  Transação exibida: {$response['body']['description']}";
    }

    /** @test */
    public function test_10_atualizar_transacao(): void
    {
        $this->test_09_exibir_transacao();

        $response = $this->apiRequest('PUT', "/transactions/{$this->transactionId}", [
            'description' => 'Salário mensal atualizado',
            'amount' => 550.00,
        ]);

        $this->assertEquals(200, $response['code']);
        $this->assertEquals('Salário mensal atualizado', $response['body']['description']);
        $this->assertEquals(550.00, $response['body']['amount']);

        echo "\n  Transação atualizada: {$response['body']['description']}, R$ 550,00";
    }

    /** @test */
    public function test_11_verificar_saldo_apos_atualizacao(): void
    {
        $this->test_10_atualizar_transacao();

        // Saldo deve ser: 1000 (inicial) + 550 (atualizado) - 200 (despesa) = 1350
        $response = $this->apiRequest('GET', "/accounts/{$this->accountId}");
        $this->assertEquals(200, $response['code']);

        $saldoEsperado = 1350.00;
        $this->assertEquals($saldoEsperado, $response['body']['balance']);

        echo "\n  Saldo após atualização: R$ " . number_format($response['body']['balance'], 2, ',', '.') . " (esperado: R$ 1.350,00)";
    }

    /** @test */
    public function test_12_excluir_transacao(): void
    {
        $this->test_11_verificar_saldo_apos_atualizacao();

        $response = $this->apiRequest('DELETE', "/transactions/{$this->transactionId}");
        $this->assertEquals(200, $response['code']);

        echo "\n  Transação excluída com sucesso.";
    }

    /** @test */
    public function test_13_verificar_saldo_apos_exclusao(): void
    {
        $this->test_12_excluir_transacao();

        // Saldo deve voltar para: 1000 (inicial) - 200 (despesa) = 800
        // (a receita de 550 foi excluída, então o saldo reverte)
        $response = $this->apiRequest('GET', "/accounts/{$this->accountId}");
        $this->assertEquals(200, $response['code']);

        $saldoEsperado = 800.00;
        $this->assertEquals($saldoEsperado, $response['body']['balance']);

        echo "\n  Saldo após exclusão: R$ " . number_format($response['body']['balance'], 2, ',', '.') . " (esperado: R$ 800,00)";
    }

    /** @test */
    public function test_14_validacao_campos_obrigatorios(): void
    {
        $this->test_01_registro_e_login();

        // Sem campos obrigatórios
        $response = $this->apiRequest('POST', '/transactions', []);
        $this->assertEquals(422, $response['code']);

        $this->assertArrayHasKey('accountId', $response['body']['errors'] ?? []);
        $this->assertArrayHasKey('categoryId', $response['body']['errors'] ?? []);
        $this->assertArrayHasKey('type', $response['body']['errors'] ?? []);
        $this->assertArrayHasKey('amount', $response['body']['errors'] ?? []);
        $this->assertArrayHasKey('description', $response['body']['errors'] ?? []);

        echo "\n  Validação de campos obrigatórios: OK (5 erros esperados)";
    }

    /** @test */
    public function test_15_validacao_tipo_invalido(): void
    {
        $this->test_14_validacao_campos_obrigatorios();

        $response = $this->apiRequest('POST', '/transactions', [
            'accountId' => $this->accountId,
            'categoryId' => $this->categoryId,
            'type' => 'invalid_type',
            'amount' => 100,
            'description' => 'Teste',
        ]);
        $this->assertEquals(422, $response['code']);

        echo "\n  Validação de tipo inválido: OK";
    }

    /** @test */
    public function test_16_validacao_valor_minimo(): void
    {
        $this->test_15_validacao_tipo_invalido();

        $response = $this->apiRequest('POST', '/transactions', [
            'accountId' => $this->accountId,
            'categoryId' => $this->categoryId,
            'type' => 'income',
            'amount' => 0,
            'description' => 'Teste',
        ]);
        $this->assertEquals(422, $response['code']);

        echo "\n  Validação de valor mínimo (0): OK";
    }

    /** @test */
    public function test_17_autorizacao_sem_token(): void
    {
        $response = $this->apiRequest('GET', '/transactions');
        $this->assertContains($response['code'], [302, 401]); // Redirect ou Unauthorized

        echo "\n  Acesso sem token: bloqueado ({$response['code']})";
    }

    private function getCategoryId(): ?string
    {
        $response = $this->apiRequest('GET', '/categorias');
        if ($response['code'] === 200 && !empty($response['body'])) {
            return $response['body'][0]['id'] ?? $response['body'][0]['id'] ?? null;
        }
        return null;
    }

    public static function tearDownAfterClass(): void
    {
        echo "\n\n==============================================";
        echo "\n  TESTES DE SISTEMA - TRANSAÇÕES FINALIZADOS";
        echo "\n==============================================\n";
    }
}
