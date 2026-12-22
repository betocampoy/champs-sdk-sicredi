# Changelog

## [0.1.1] - 2026-12-22

### Corrigido
- Comandos de instrução sem corpo (`baixarBoleto`, `cancelarAbatimento`, `sustarProtestoEBaixar`, ...)
  enviam `{}`: sem corpo o Sicredi respondia 400 sem detalhe (visto na primeira baixa em produção).

## [0.1.0] - 2026-11-26

### Adicionado
- `SicrediCobrancaClient`: API de Cobrança v3.9.1. Cadastro de boleto tradicional, híbrido e com
  split, consultas v1 e v2, PDF, comandos de instrução, conciliação e contrato de webhook.
- `SicrediPixClient`: API Pix v2.9.0. Cobranças imediata e com vencimento, Pix recebidos,
  conciliação por período, devolução e webhook, com mTLS.
- `TokenStoreInterface` com `InMemoryTokenStore` e `Psr6TokenStore`.
- `NossoNumero` (geração e validação do dígito), `Txid` e `Periodo`.
- `EventoCobranca` e `NotificacaoPix`, para ler os webhooks recebidos.
- `FakeSicrediCobranca` e `FakeSicrediPix`, para os testes da aplicação.
- `PixCredentials::HOST_HOMOLOGACAO` e `$versaoCobranca` (`v2` ou `v3`) para a cobrança imediata.
- `PixCredentials::fromCertificate()`: certificado aberto pelo champs-certificate (guardado no
  banco), gravado em arquivos temporários apagados ao fim. Nova dependência:
  `betocampoy/champs-certificate` ^1.0.
- `SymfonyHttpClientAdapter` envia o User-Agent `champs-sdk-sicredi/...`: o firewall da borda do
  Sicredi responde "Access Denied" (HTML, 403) ao User-Agent padrão do Symfony, o que parecia erro
  de mTLS. Configurável no construtor.
- Listagens Pix (`listarPix`, `listarCobrancas`, `listarCobrancasVencimento`) limitam o `fim` do
  período ao momento atual: o Sicredi recusa `fim` no futuro (400 "(fim)"), o que quebrava a
  consulta do dia de hoje (`Periodo::diaEmBrasilia`).
- `FakeSicrediPix` grava `calendario.criacao` em UTC com `Z`, como o Sicredi devolve: com o fuso
  local, a aplicação não percebia que precisa converter o horário antes de gravar.
- `SicrediCobrancaInterface::autenticar()`: só pede o token (o "testar conexão" da aplicação), sem
  depender de um recurso de consulta. `FakeSicrediCobranca` conta as chamadas em `$autenticacoes`.
- `buscarTitulos()` lança `UnsupportedInSandboxException` no sandbox: o recurso não existe lá (404
  "No static resource v1/boletos/cadastrados", visto em 2026-11-26).
- `examples/homologacao_pix.php`: lê o certificado de um PFX, testa `/api/v2/cob` e `/api/v3/cob`,
  aceita a cadeia de CA e os escopos por variável e, no modo `evidencia`, gera os 3 QR Codes pedidos
  pelo Sicredi.
