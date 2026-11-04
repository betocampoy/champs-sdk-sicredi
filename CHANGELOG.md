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
