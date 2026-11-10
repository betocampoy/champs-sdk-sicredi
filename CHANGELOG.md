# Changelog

## [Não publicado]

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
- `examples/homologacao_pix.php`: lê o certificado de um PFX, testa `/api/v2/cob` e `/api/v3/cob`,
  aceita a cadeia de CA e os escopos por variável e, no modo `evidencia`, gera os 3 QR Codes pedidos
  pelo Sicredi.
