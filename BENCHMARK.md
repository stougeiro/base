[English](BENCHMARK.md) | [Português](BENCHMARK.pt.md)

# Benchmark

Reference benchmark for the HTTP overhead of `stougeiro/base`.

This measures the Base request lifecycle behind nginx and PHP-FPM, not a
complete application. Database queries, external services, serialization,
uploads, and business rules are outside this measurement.

## Environment

| Item | Value |
| --- | --- |
| Base revision | `3650138` |
| Date | 2026-12-05 |
| Host | Docker Desktop on WSL2 |
| CPU | 4 vCPU |
| Memory | 5.8 GiB |
| PHP | 8.3.37 FPM Alpine |
| PHP-FPM | static pool, 80 workers |
| nginx | 1.31.8 Alpine |
| OPcache | enabled, `validate_timestamps=0`, JIT off |
| Load generator | k6 v2.3.0 in Docker |
| Docker | 29.9.2 |

The endpoint did not use routing, module middleware, database, cache, or
external calls. It isolates the Base kernel and HTTP stack overhead.

```text
request -> nginx -> PHP-FPM -> Kernel::create() -> Kernel::handle() -> 200 "ok"
```

The harness was temporary and is not part of the package. It used
`composer install --no-dev`, no PCOV, and no Xdebug.

## Workload

Warmup:

- 10 VUs for 15 seconds.
- Result: 3,739.94 req/s, p95 4.96 ms, p99 6.99 ms.

Measurement:

- `constant-arrival-rate`
- 60 seconds per run
- 200 preallocated VUs for 500, 750, and 1000 req/s
- 1,200 preallocated VUs for saturation steps at 1,250 req/s and above
- Failed saturation steps were retried once with 2,400 VUs
- 0 HTTP failures, 0 dropped iterations, p95 <= 100 ms, p99 <= 200 ms

## Operational envelope

Three runs per rate. All runs passed with zero failed requests and zero dropped
iterations.

| Target | Run | RPS | Median | p95 | p99 | Max |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 500 | 1 | 499.99 | 0.958 ms | 1.457 ms | 2.006 ms | 16.787 ms |
| 500 | 2 | 500.00 | 0.903 ms | 1.158 ms | 1.548 ms | 8.875 ms |
| 500 | 3 | 500.00 | 0.951 ms | 2.587 ms | 10.850 ms | 100.157 ms |
| 750 | 1 | 749.99 | 0.925 ms | 1.349 ms | 2.202 ms | 52.939 ms |
| 750 | 2 | 750.00 | 0.977 ms | 1.398 ms | 2.150 ms | 9.090 ms |
| 750 | 3 | 749.99 | 1.037 ms | 1.560 ms | 2.757 ms | 51.554 ms |
| 1000 | 1 | 999.98 | 1.122 ms | 2.088 ms | 4.841 ms | 48.018 ms |
| 1000 | 2 | 999.99 | 1.154 ms | 2.013 ms | 4.000 ms | 27.054 ms |
| 1000 | 3 | 999.98 | 1.046 ms | 1.556 ms | 2.730 ms | 13.727 ms |

At 1,000 req/s, a separate resource-instrumented run measured:

- PHP-FPM: 0.552 CPU cores, approximately 72 MiB resident, peak 74 MiB.
- nginx: 0.445 CPU cores, approximately 11 MiB current heap, peak 51 MiB.
- Total application stack: approximately 1.0 of the 4 available cores.
- No failed requests, no dropped iterations, p95 2.35 ms, p99 5.97 ms.

Conclusion: **500, 750, and 1,000 req/s are sustained with substantial latency
and CPU headroom** for this no-op Base/HTTP path.

## Saturation sweep

The sweep used the historical steps and continued until the first failure after
the allowed retry.

| Target | RPS | Median | p95 | p99 | Max | Dropped | Failed | Result |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- |
| 1,250 | 1,249.94 | 1.051 ms | 1.786 ms | 4.197 ms | 32.513 ms | 0 | 0 | pass |
| 1,500 | 1,499.90 | 1.217 ms | 4.325 ms | 84.743 ms | 413.574 ms | 0 | 0 | pass |
| 1,750 | 1,749.93 | 1.394 ms | 4.852 ms | 15.305 ms | 271.241 ms | 0 | 0 | pass |
| 2,000 | 1,999.92 | 1.774 ms | 8.845 ms | 25.982 ms | 132.285 ms | 0 | 0 | pass |
| 2,500 | 2,462.76 | 3.899 ms | 121.448 ms | 482.488 ms | 1,068.935 ms | 1,200 | 0 | fail |
| 2,500 retry | 2,441.00 | 7.197 ms | 540.600 ms | 835.632 ms | 2,385.225 ms | 3,522 | 982 checks | fail |
| 3,000 | 2,963.43 | 36.343 ms | 198.422 ms | 444.390 ms | 1,034.888 ms | 2,084 | 0 | fail |
| 3,000 retry | 2,991.67 | 116.262 ms | 401.121 ms | 525.628 ms | 1,118.112 ms | 1 | 512 checks | fail |

The first failure after retry was at 2,500 req/s. Doubling VUs made the 2,500
step worse, and the 3,000 step also failed after retry. This is consistent with
host/load-generator saturation rather than an HTTP correctness failure: there
were no HTTP connection failures in the initial 2,500/3,000 runs, but latency
and dropped iterations rose sharply.

Maximum sustained rate under the strict thresholds was **2,000 req/s**.

## Interpretation

For this no-op endpoint:

- 500 req/s: wide margin.
- 750 req/s: wide margin.
- 1,000 req/s: wide margin, with approximately 1 of 4 CPU cores used.
- 2,000 req/s: still within p95/p99 thresholds.
- 2,500 req/s: first failure after retry.
- 3,000 req/s: sustained only with severe latency and failures/drops.

These numbers describe the Base kernel and HTTP stack overhead. They do not
guarantee throughput for a complete application. A real endpoint must be
measured because database, views, I/O, serialization, and business rules
consume part of the latency budget.

With 80 FPM workers, the rough capacity limit remains:

```text
throughput = workers / average request latency
```

At 1,000 req/s, the average latency budget is 80 ms before all workers are
occupied. The measured no-op p95 stayed around 2 ms, leaving substantial room
for application work.

## Reproducing

Use an FPM stack with OPcache enabled, a production-like FPM pool, and a real
k6 load generator.

- PHP 8.3 FPM Alpine;
- nginx 1.31.8 Alpine;
- OPcache enabled, `validate_timestamps=0`, JIT off;
- static FPM pool with 80 workers;
- `composer install --no-dev`;
- no PCOV or Xdebug;
- k6 using `constant-arrival-rate`, not VU ramping;
- 60 seconds per run;
- 200 preallocated VUs for 500-1,000 req/s;
- 1,200 preallocated VUs for 1,250 req/s and above;
- retry a failed saturation step once with doubled VUs;
- treat dropped iterations as a failed step;
- keep the host clean and record background contention;
- for a true capacity ceiling, put k6 on a separate machine from the server.

The endpoint is intentionally no-op:

```php
container()->singleton(RequestHandlerInterface::class, static fn (): RequestHandlerInterface => new class implements RequestHandlerInterface {
    public function handle(RequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $response->withBody('ok');
    }
});
```

Then:

```php
$kernel = Kernel::create();

try {
    $kernel->handle(new Request())->send();
} finally {
    $kernel->terminate();
}
```
