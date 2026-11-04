# betocampoy/champs-sdk-sicredi

SDK PHP para duas APIs do Sicredi, usadas para receber de clientes:

| API | Para quê | Client |
|---|---|---|
| **Cobrança** (v3.9.1) | Boletos tradicionais e híbridos, comandos de instrução, conciliação e webhook | `SicrediCobrancaClient` |
| **Pix** (padrão Bacen, v2.9.0) | Cobranças Pix, Pix recebidos, conciliação, devolução e webhook | `SicrediPixClient` |

**O que o SDK é:** a camada de comunicação e as regras dos contratos do Sicredi. **O que ele não
é:** ele não conhece tenant, Unidade, fatura, Doctrine, banco nem fila. Isso é da aplicação.

**Fora do escopo:** pagar Pix ou boleto a terceiros (é a API Multipag), Pix Automático, lotes de
cobrança, gestão de locations e CNAB.

## Requisitos

- PHP >= 8.2
- `symfony/http-client` ^6.4 ou ^7 e `psr/cache` ^2 ou ^3
- Cobrança: `x-api-key`, código do beneficiário, cooperativa, posto e código de acesso
- Pix: Client ID, Client Secret, certificado e chave privada em PEM, e chave Pix

Cada API tem sua própria contratação. Veja [Como obter as credenciais](#como-obter-as-credenciais).

## Instalação

O pacote vem do GitHub, por tag:

```json
{
  "repositories": [
    { "type": "vcs", "url": "https://github.com/betocampoy/champs-sdk-sicredi.git" }
  ],
  "require": { "betocampoy/champs-sdk-sicredi": "^0.1" }
}
```

## Boletos (API de Cobrança)

```php
use BetoCampoy\Champs\SicrediSdk\Auth\Psr6TokenStore;
use BetoCampoy\Champs\SicrediSdk\Cobranca\CobrancaCredentials;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\NovoBoleto;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\Pagador;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\Ambiente;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\EspecieDocumento;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoCobranca;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Enum\TipoPessoa;
use BetoCampoy\Champs\SicrediSdk\Cobranca\SicrediCobrancaClient;

$cobranca = SicrediCobrancaClient::create(
    new CobrancaCredentials($apiKey, '12345', '6789', '03', $codigoAcesso),
    Ambiente::PRODUCAO,
    new Psr6TokenStore($cache),
);

$boleto = $cobranca->cadastrarBoleto(new NovoBoleto(
    TipoCobranca::HIBRIDO,
    EspecieDocumento::DUPLICATA_SERVICO_INDICACAO,
    new DateTimeImmutable('2026-12-10'),
    '500.00',
    'FAT0001',      // seuNumero: até 10 caracteres
    new Pagador(TipoPessoa::JURIDICA, '12.345.678/0001-95', 'EMPRESA EXEMPLO LTDA'),
));

$boleto->nossoNumero;     // guarde: identifica o boleto nas próximas chamadas
$boleto->linhaDigitavel;
$boleto->qrCode;          // Pix copia e cola do boleto híbrido

$pdf = $cobranca->imprimirBoleto($boleto->linhaDigitavel);   // bytes do PDF
$situacao = $cobranca->consultarBoleto($boleto->nossoNumero);
$situacao->isLiquidado();
```

Comandos: `baixarBoleto`, `alterarVencimento`, `alterarDesconto`, `alterarDataDesconto`,
`alterarJuros`, `alterarSeuNumero`, `concederAbatimento`, `cancelarAbatimento`, `pedirProtesto`,
`sustarProtestoEBaixar`, `sustarProtestoEManter`, `cancelarProtestoAutomatico`,
`incluirNegativacao` e `excluirNegativacaoEBaixar`.

Eles são **assíncronos**: `ComandoAceito` quer dizer que o Sicredi recebeu a instrução, não que ela
foi concluída. Confira o resultado em `consultarBoleto`.

### Conciliação de boletos

```php
$pagina = 0;
do {
    $liquidados = $cobranca->liquidadosDoDia($dia, $pagina++);
    foreach ($liquidados->itens as $item) {
        // $item->nossoNumero, $item->valorLiquidado, $item->tipoLiquidacao
    }
} while ($liquidados->temProxima);
```

Também há `movimentacoesFinanceiras` (Francesinha) e `consultarBoletoComDataMovimento` (consulta
v2, com a data contábil de liquidações em fim de semana).

### Regras que o SDK aplica

| Situação | O que acontece |
|---|---|
| Híbrido com `dataInicioJuros` ou `dataInicioMulta` | **Recusado.** O Sicredi registraria um boleto sem QR Code, sem avisar |
| Juros percentual sem período | Recusado |
| Protesto e negativação automáticos juntos, ou sem endereço do pagador | Recusado |
| Desconto antecipado com escalonado | Recusado |
| Texto acima do limite (ex.: nome do pagador com mais de 40 caracteres) | Recusado: abreviar é decisão da aplicação |
| Webhook ou consulta v2 no sandbox | `UnsupportedInSandboxException`: só existem em Produção |

### Não duplicar boleto

O SDK **nunca repete** um cadastro depois de falha de rede, porque o título pode ter sido registrado.
Em uma `TransportException`, confira com `buscarTitulos(seuNumero: ...)` antes de reenviar. O Sicredi
só encontra títulos emitidos há menos de 48 horas.

### Nosso Número

Se omitido, o Sicredi gera. Para controlar o número, use
`NossoNumero::gerar($cooperativa, $posto, $beneficiario, $ano, $byte, $sequencial)`.

## Pix

```php
use BetoCampoy\Champs\SicrediSdk\Auth\Psr6TokenStore;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\Devedor;
use BetoCampoy\Champs\SicrediSdk\Pix\Dto\NovaCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\PixCredentials;
use BetoCampoy\Champs\SicrediSdk\Pix\SicrediPixClient;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Periodo;
use BetoCampoy\Champs\SicrediSdk\Pix\Support\Txid;

$pix = SicrediPixClient::create(
    new PixCredentials($clientId, $clientSecret, '/seguro/cert.pem', '/seguro/key.pem'),
    new Psr6TokenStore($cache),
);

$txid = Txid::gerar();   // guarde antes da chamada, para conferir depois de uma falha de rede
$cobranca = $pix->criarCobranca(
    new NovaCobranca($chavePix, '100.00', devedor: new Devedor('12345678000195', 'Empresa Exemplo')),
    $txid,
);

$cobranca->pixCopiaECola;   // a API não gera a imagem: passe para o seu gerador de QR Code
$pix->consultarCobranca($txid)->isPaga();
```

Cobrança com vencimento: `criarCobrancaVencimento($txid, new NovaCobrancaVencimento(...))`.

### Conciliação de Pix

As consultas usam UTC. `Periodo::diaEmBrasilia()` já monta o dia de Brasília:

```php
$periodo = Periodo::diaEmBrasilia(new DateTimeImmutable('2026-11-03'));   // 03:00Z até 02:59:59Z
$pagina = 0;
do {
    $recebidos = $pix->listarPix($periodo, pagina: $pagina++);
    foreach ($recebidos->itens as $recebido) {
        // $recebido->endToEndId: referência única para a baixa idempotente
        // $recebido->txid: cobrança de origem, quando houver
        // $recebido->valor, $recebido->valorDevolvido()
    }
} while ($recebidos->temProxima());
```

### Devolução

Pode ser pedida em até 90 dias depois do recebimento. O resultado final chega depois: consulte
`consultarDevolucao` ou aguarde o webhook.

```php
$pix->solicitarDevolucao($endToEndId, 'DEV0001', '10.00');
```

### Escopos

O padrão é `PixCredentials::ESCOPOS_PADRAO`. Se a credencial não tiver um dos escopos, **o token
falha com 400**: passe em `$escopos` só os da sua modalidade. A devolução exige `pix.write`, que
está no OpenAPI, mas não na lista de escopos do guia do Sicredi.

## Webhooks

Os dois endpoints devem responder 200 rápido e processar em fila. No de Cobrança, o limite é de 10
segundos e a URL precisa de HTTPS com certificado não autoassinado e TLS 1.2.

**O corpo do webhook é só um aviso.** Antes da baixa financeira, confirme pela API de consulta.

```php
use BetoCampoy\Champs\SicrediSdk\Cobranca\Dto\DadosContratoWebhook;
use BetoCampoy\Champs\SicrediSdk\Cobranca\Webhook\EventoCobranca;
use BetoCampoy\Champs\SicrediSdk\Pix\Webhook\NotificacaoPix;
use BetoCampoy\Champs\SicrediSdk\Support\WebhookToken;

// Cobrança: contratar uma vez. A API não assina os eventos: header e token são a proteção.
$cobranca->contratarWebhook(new DadosContratoWebhook('https://app/webhook/cobranca', header: 'x-webhook-token', token: $segredo));

// No endpoint de Cobrança:
if (!WebhookToken::confere($segredo, $request->headers->get('x-webhook-token'))) { /* 401 */ }
$evento = EventoCobranca::fromJson($request->getContent());
// enfileire $evento->nossoNumero e, no worker: $cobranca->consultarBoleto(...)

// Pix: o Sicredi acrescenta /pix à URL e só notifica Pix com txid.
$pix->configurarWebhook($chavePix, 'https://app/webhook');   // recebe em https://app/webhook/pix
$notificacao = NotificacaoPix::fromJson($request->getContent());
// enfileire cada $notificacao->pix e, no worker: $pix->consultarPix($endToEndId)
```

Pix **sem txid** (chave ou QR estático) não gera webhook. Para pegar esses recebimentos, rode a
conciliação por período.

## Token

Os dois clients reaproveitam o token. Como cada request PHP é um processo novo, **produção precisa
de `Psr6TokenStore`**: o padrão em memória faria um login por request, e no Pix o excesso de tokens
pode causar bloqueio temporário. O token é segredo: use um cache que não seja exposto.

Na Cobrança, o SDK renova com `refresh_token` e só refaz o login quando ele expira ou é recusado.

## Várias contas

As credenciais são por conta, e o client atende uma conta. Quem integra várias cria um client para
cada uma; os tokens não se misturam, mesmo com o mesmo cache.

## Symfony

```yaml
services:
    BetoCampoy\Champs\SicrediSdk\Auth\Psr6TokenStore:
        arguments: ['@cache.app']
```

Injete sempre as **interfaces** `SicrediCobrancaInterface` e `SicrediPixInterface`. Nos testes, troque
por `Testing\FakeSicrediCobranca` e `Testing\FakeSicrediPix`, que simulam o ciclo em memória:

```php
$fake = new FakeSicrediCobranca();
$boleto = $fake->cadastrarBoleto($novoBoleto);
$fake->simularLiquidacao($boleto->nossoNumero);

$fakePix = new FakeSicrediPix();
$fakePix->criarCobranca($novaCobranca, $txid);
$corpoDoWebhook = $fakePix->simularPagamento($txid);
```

## Erros

| Exceção | Quando |
|---|---|
| `ValidationException` | 400: campo inválido. No Pix, também escopo não habilitado |
| `AuthenticationException` | 401, depois de uma nova tentativa com outro token |
| `ForbiddenException` | 403. No Pix: certificado e chave não correspondem, arquivo DER sem conversão para PEM ou thumbprint diferente |
| `NotFoundException` | 404 |
| `BusinessRuleException` | 422: ex.: título já liquidado |
| `RateLimitException` | 429 |
| `ApiException` | Base das anteriores e demais respostas de erro, com `getHttpStatus()` e `getResponseBody()` |
| `TransportException` | Rede, timeout, DNS ou TLS: **a operação pode ter sido concluída** |
| `UnsupportedInSandboxException` | Webhook ou consulta v2 de Cobrança no sandbox |
| `InvalidWebhookException` | Corpo de webhook que não pôde ser lido |

Dados inválidos antes de chamar a API lançam `\InvalidArgumentException`.

## Como obter as credenciais

**Cobrança**
1. Contrate a Cobrança na modalidade API (Cobrança Online) com a cooperativa, que informa o código
   do beneficiário. Para boleto híbrido, peça também a modalidade híbrida.
2. No [Portal do Desenvolvedor](https://developer.sicredi.com.br/), crie uma aplicação com a API de
   Cobrança e a de Autenticação de Parceiros. Abra um chamado para liberar a `x-api-key`.
3. No Internet Banking, com perfil Master: Cobrança > Código de Acesso > Gerar.

**Pix**
1. Peça a adesão à API Pix à cooperativa e guarde o ID de Adesão enviado por e-mail.
2. Tenha uma chave Pix vinculada à conta.
3. No Portal, abra o chamado "Acesso à API Pix" e informe o ID de Adesão.
4. Registre o CSR e, depois da validação, baixe o certificado e a chave privada. Gere o Client ID e
   o Client Secret.
5. Para homologação, abra o chamado "Cadastro Ambiente Homologação API PIX". O host é informado pelo
   Sicredi. Acompanhe o vencimento do certificado: vencido, ele interrompe a integração.

## Pontos a validar

Os testes automatizados usam HTTP simulado e os contratos oficiais. Nada foi executado ainda contra
o Sicredi com credenciais válidas. `examples/homologacao_cobranca.php` e
`examples/homologacao_pix.php` percorrem o caminho real. Antes de produção, confirme:

| Ponto | Situação | Como resolver |
|---|---|---|
| Formato de `tipoJuros`, `tipoMulta` e `tipoDesconto` | O OpenAPI oficial diz `A - VALOR`; clientes da comunidade enviam `VALOR` | Roteiro de homologação. Se falhar, ajustar `Cobranca\Enum\TipoValor` |
| Corpo do webhook de Cobrança | A doc não publica. O SDK exige só `nossoNumero`; `movimento` e `idEventoWebhook` vêm de leitura de melhor esforço | Registrar o primeiro evento real (não há webhook no sandbox) |
| `header` e `token` do contrato de webhook | Estão no guia, mas não no OpenAPI | Conferir na primeira contratação em produção |
| Certificado de CA do Pix | A doc não cita. `PixCredentials` aceita `caFile`, caso a cadeia não seja reconhecida | Homologação Pix |

## Fontes

Documentação oficial do Sicredi, consultada em 03/11/2026:
[Cobrança](https://developers.sicredi.com.br/public/docs/getting-started-billing) e
[Pix](https://developers.sicredi.com.br/public/docs/getting-started-pix).

## Testes

```bash
composer install
vendor/bin/phpunit
```
