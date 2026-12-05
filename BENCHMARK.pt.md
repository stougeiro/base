[English](BENCHMARK.md) | [Português](BENCHMARK.pt.md)

# Benchmark

Benchmark de referência para o overhead HTTP do `stougeiro/base`.

Isto mede o ciclo de vida da requisição do Base atrás de nginx e PHP-FPM, não
uma aplicação completa. Bancos de dados, serviços externos, serialização,
uploads e regras de negócio ficam fora desta medição.

## Ambiente

| Item | Valor |
| --- | --- |
| Revisão do Base | `3650138` |
| Data | 2026-12-05 |
| Host | Docker Desktop em WSL2 |
| CPU | 4 vCPU |
| Memória | 5.8 GiB |
| PHP | 8.3.37 FPM Alpine |
| PHP-FPM | pool estático, 80 workers |
| nginx | 1.31.8 Alpine |
| OPcache | habilitado, `validate_timestamps=0`, JIT off |
| Gerador de carga | k6 v2.3.0 em Docker |
| Docker | 29.9.2 |

O endpoint não usou rotas, middleware de módulo, banco, cache ou chamadas
externas. Ele isola o kernel do Base e o overhead da stack HTTP.

```text
requisição -> nginx -> PHP-FPM -> Kernel::create() -> Kernel::handle() -> 200 "ok"
```

O harness foi temporário e não faz parte do pacote. Ele usou
`composer install --no-dev`, sem PCOV e sem Xdebug.

## Carga

Warmup:

- 10 VUs por 15 segundos.
- Resultado: 3.739,94 req/s, p95 4,96 ms, p99 6,99 ms.

Medição:

- `constant-arrival-rate`
- 60 segundos por execução
- 200 VUs pré-alocados para 500, 750 e 1000 req/s
- 1.200 VUs pré-alocados para passos de saturação a partir de 1.250 req/s
- Passos de saturação com falha foram repetidos uma vez com 2.400 VUs
- 0 falhas HTTP, 0 iterações descartadas, p95 <= 100 ms, p99 <= 200 ms

## Envelope operacional

Três execuções por taxa. Todas passaram com zero requisições falhas e zero
iterações descartadas.

| Alvo | Execução | RPS | Mediana | p95 | p99 | Máx |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 500 | 1 | 499,99 | 0,958 ms | 1,457 ms | 2,006 ms | 16,787 ms |
| 500 | 2 | 500,00 | 0,903 ms | 1,158 ms | 1,548 ms | 8,875 ms |
| 500 | 3 | 500,00 | 0,951 ms | 2,587 ms | 10,850 ms | 100,157 ms |
| 750 | 1 | 749,99 | 0,925 ms | 1,349 ms | 2,202 ms | 52,939 ms |
| 750 | 2 | 750,00 | 0,977 ms | 1,398 ms | 2,150 ms | 9,090 ms |
| 750 | 3 | 749,99 | 1,037 ms | 1,560 ms | 2,757 ms | 51,554 ms |
| 1000 | 1 | 999,98 | 1,122 ms | 2,088 ms | 4,841 ms | 48,018 ms |
| 1000 | 2 | 999,99 | 1,154 ms | 2,013 ms | 4,000 ms | 27,054 ms |
| 1000 | 3 | 999,98 | 1,046 ms | 1,556 ms | 2,730 ms | 13,727 ms |

Em 1.000 req/s, uma execução separada com instrumentação de recursos mediu:

- PHP-FPM: 0,552 núcleos de CPU, aproximadamente 72 MiB residentes, pico de 74 MiB.
- nginx: 0,445 núcleos de CPU, aproximadamente 11 MiB atuais, pico de 51 MiB.
- Stack total da aplicação: aproximadamente 1,0 dos 4 núcleos disponíveis.
- Sem requisições falhas, sem iterações descartadas, p95 2,35 ms, p99 5,97 ms.

Conclusão: **500, 750 e 1.000 req/s são sustentados com folga substancial de
latência e CPU** para este caminho no-op Base/HTTP.

## Varredura de saturação

A varredura usou os passos históricos e continuou até a primeira falha após o
retry permitido.

| Alvo | RPS | Mediana | p95 | p99 | Máx | Descartadas | Falhas | Resultado |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| 1.250 | 1.249,94 | 1,051 ms | 1,786 ms | 4,197 ms | 32,513 ms | 0 | 0 | passou |
| 1.500 | 1.499,90 | 1,217 ms | 4,325 ms | 84,743 ms | 413,574 ms | 0 | 0 | passou |
| 1.750 | 1.749,93 | 1,394 ms | 4,852 ms | 15,305 ms | 271,241 ms | 0 | 0 | passou |
| 2.000 | 1.999,92 | 1,774 ms | 8,845 ms | 25,982 ms | 132,285 ms | 0 | 0 | passou |
| 2.500 | 2.462,76 | 3,899 ms | 121,448 ms | 482,488 ms | 1.068,935 ms | 1.200 | 0 | falhou |
| 2.500 retry | 2.441,00 | 7,197 ms | 540,600 ms | 835,632 ms | 2.385,225 ms | 3.522 | 982 checks | falhou |
| 3.000 | 2.963,43 | 36,343 ms | 198,422 ms | 444,390 ms | 1.034,888 ms | 2.084 | 0 | falhou |
| 3.000 retry | 2.991,67 | 116,262 ms | 401,121 ms | 525,628 ms | 1.118,112 ms | 1 | 512 checks | falhou |

A primeira falha após retry foi em 2.500 req/s. Dobrar VUs piorou o passo de
2.500, e o passo de 3.000 também falhou após retry. Isso é consistente com
saturação de host/gerador de carga, não com falha de correção HTTP: não houve
falhas de conexão HTTP nas execuções iniciais de 2.500/3.000, mas latência e
iterações descartadas subiram acentuadamente.

A maior taxa sustentada sob os limites rígidos foi **2.000 req/s**.

## Interpretação

Para este endpoint no-op:

- 500 req/s: margem ampla.
- 750 req/s: margem ampla.
- 1.000 req/s: margem ampla, com aproximadamente 1 dos 4 núcleos de CPU usado.
- 2.000 req/s: ainda dentro dos limites de p95/p99.
- 2.500 req/s: primeira falha após retry.
- 3.000 req/s: sustentado apenas com latência severa e falhas/descartes.

Esses números descrevem o kernel do Base e o overhead da stack HTTP. Eles não
garantem throughput de uma aplicação completa. Um endpoint real precisa ser
medido, pois banco, views, I/O, serialização e regras de negócio consomem parte
do orçamento de latência.

Com 80 workers FPM, o limite aproximado de capacidade continua:

```text
throughput = workers / latência média da requisição
```

Em 1.000 req/s, o orçamento médio de latência é 80 ms antes de todos os workers
ficarem ocupados. O p95 no-op medido ficou em torno de 2 ms, deixando espaço
substancial para trabalho da aplicação.

## Reprodução

Use uma stack FPM com OPcache habilitado, pool FPM de produção e gerador k6 real.

- PHP 8.3 FPM Alpine;
- nginx 1.31.8 Alpine;
- OPcache habilitado, `validate_timestamps=0`, JIT off;
- pool FPM estático com 80 workers;
- `composer install --no-dev`;
- sem PCOV ou Xdebug;
- k6 usando `constant-arrival-rate`, não rampa de VUs;
- 60 segundos por execução;
- 200 VUs pré-alocados para 500–1.000 req/s;
- 1.200 VUs pré-alocados para 1.250 req/s e acima;
- repetir uma vez um passo de saturação com falha, dobrando VUs;
- tratar iterações descartadas como passo com falha;
- manter o host limpo e registrar contenção de fundo;
- para um teto real, coloque o k6 em outra máquina.

O endpoint é intencionalmente no-op:

```php
container()->singleton(RequestHandlerInterface::class, static fn (): RequestHandlerInterface => new class implements RequestHandlerInterface {
    public function handle(RequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $response->withBody('ok');
    }
});
```

Depois:

```php
$kernel = Kernel::create();

try {
    $kernel->handle(new Request())->send();
} finally {
    $kernel->terminate();
}
```
