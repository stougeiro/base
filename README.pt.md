[English](README.md) | [Português](README.pt.md)

![PHP](https://img.shields.io/badge/PHP-%20^8.3-777BB4)
![PHPStan-Level](https://img.shields.io/badge/PHPStan-Level%209-224488)
![Pest-php](https://img.shields.io/badge/Tests-Passed-019733)
![License](https://img.shields.io/badge/License-MIT-777)

# Base

Fundamento opinativo em PHP 8.3 para pequenas aplicações HTTP e APIs.

O Base fornece o ciclo de vida da requisição, tratamento de erros, configuração e logging, além das implementações FPM que atendem aos contratos compartilhados de módulo e controller. Esses contratos vivem em `stougeiro/base-contract`. O Base para deliberadamente na fronteira HTTP: roteamento concreto, cache, views e montagem da aplicação pertencem à aplicação.

O objetivo é um núcleo pequeno, explícito, fácil de inspecionar, substituir e testar.

## ✨ Recursos

- **Kernel runtime-neutral**: providers registram e inicializam, módulos se configuram, a requisição é tratada e os providers terminam. O kernel pode ser criado por requisição (FPM) ou mantido por worker em um runtime long-running.
- **Emitter fatal substituível**: o FPM traz um emitter apoiado em `Fallback`; outro runtime pode fornecer o seu sem alterar o kernel.
- **Módulos autocontidos**: um módulo é dono das suas rotas, middleware e controllers. Apenas a classe do provider é referenciada globalmente.
- **Rotas e controllers**: variáveis de rota viram atributos da requisição, middleware roda ao redor dos controllers, `OPTIONS` é respondido automaticamente e verbos inválidos recebem `405` com header `Allow`.
- **Erros consistentes**: respostas HTML ou JSON, `HttpException`, IDs de referência, respostas seguras em produção e logging configurável.
- **Bootstrap seguro**: modos `development`, `staging` e `production` com padrões seguros.
- **Helpers de configuração**: `env.json` e `config/*.php` com notação de ponto. `env()` é estrito e sem padrão; `config()` aceita padrões.
- **Registro de paths**: `Path` resolve diretórios reais e falha explicitamente em paths inválidos ou duplicados.
- **Camada de serviço pequena**: implementação imutável de `Result`; contratos de action/check vêm de `stougeiro/base-contract`.
- **Ferramentas de qualidade**: PHPStan nível 9 e suíte Pest.

---

## 📦 Instalação

Instale via Composer:

```bash
composer require stougeiro/base
```

### Requisitos

- PHP 8.3 ou superior.
- `ext-json`.

### O que o Base não inclui

- Definições de contrato; elas vivem em `stougeiro/base-contract`.
- Um router ou repositório de rotas concreto.
- Implementação de cache.
- Engine de view ou registro de views.
- Providers de aplicação.
- Um skeleton de projeto.

Essas são decisões da aplicação. Padrões de referência vivem em [stougeiro/app](https://github.com/stougeiro/app) e [stougeiro/skeleton](https://github.com/stougeiro/skeleton).

## ⚡ Performance

O Base traz um ciclo de vida FPM e um kernel runtime-neutral. Com OPcache e route caching, o overhead do framework é pequeno comparado a banco e rede.

No benchmark de referência no-op com 80 workers FPM em PHP 8.3, o Base sustentou **500, 750 e 1.000 req/s**, com três execuções de cada e **zero requisições falhas ou descartadas**. O p95 ficou em até **2,6 ms** e o p99 em até **10,9 ms**. Em 1.000 req/s, a stack usou aproximadamente **um dos quatro núcleos de CPU**. A maior taxa sustentada sob os mesmos limites foi **2.000 req/s**; a primeira falha após retry foi em **2.500 req/s**. Isso mede a camada Base/HTTP, não uma aplicação completa.

Throughput e latência reais dependem de banco, serviços externos, logging, serialização e dimensionamento de workers. Veja [BENCHMARK.pt.md](BENCHMARK.pt.md).

## 🚀 Exemplo de uso

O Base não gera uma aplicação. O exemplo assume que a aplicação já registrou seu router e pipeline de requisição.

```php
<?php

// public/index.php
declare(strict_types=1);

use Sourcerer\Http\Kernel;
use Sourcerer\Path;
use STDW\Http\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

Path::register('root', dirname(__DIR__));
Path::register('config', 'config/', 'root');
Path::register('logs', 'storage/log/', 'root');

$kernel = Kernel::create();

try {
    $kernel->handle(new Request())->send();
} finally {
    $kernel->terminate();
}
```

`Path::register()` exige que o diretório exista. Chaves duplicadas e paths inválidos falham imediatamente.

Crie `env.json` na raiz do projeto:

```json
{
  "environment": "development",
  "app": {
    "name": "My App"
  }
}
```

`environment` é obrigatório. Valores inválidos, JSON malformado ou arquivo ausente caem para produção:

- `development` expõe detalhes e instala o handler de desenvolvimento;
- `staging` responde como produção, mas loga traces completos;
- `production` loga traces apenas para `5xx`.

Registre providers e módulos em `config/app.php`:

```php
<?php

use App\HelloWorld\HelloWorldModuleProvider;

return [
    'providers' => [
        // Providers da aplicação que ligam router e pipeline.
    ],

    'modules' => [
        HelloWorldModuleProvider::class,
    ],
];
```

Um módulo carrega apenas a própria superfície:

```php
<?php

declare(strict_types=1);

namespace App\HelloWorld;

use Sourcerer\Contract\Module\ModuleProviderAbstract;

final class HelloWorldModuleProvider extends ModuleProviderAbstract
{
    public function configure(): void
    {
        $this->routes(__DIR__ . '/Config/routes.php');
        $this->middlewares(__DIR__ . '/Config/middlewares.php');
    }
}
```

O exemplo de roteamento usa `stougeiro/router`. Ele é dependência da aplicação, não requisito do Base.

Para controllers, middleware e providers completos, use [stougeiro/app](https://github.com/stougeiro/app) ou [stougeiro/skeleton](https://github.com/stougeiro/skeleton).

---

## 🧠 Por quê?

### API-first por padrão

O Base não tem camada de view nem dependência de apresentação. Aplicações que precisam de HTML podem integrar a própria camada sem carregar abstrações de view no núcleo.

### Módulos explícitos

Módulos são listados na configuração. Rotas e middleware são declarados em arquivos. Apenas o provider do módulo é global.

Isso evita descoberta implícita e acoplamento escondido, mantendo os módulos fáceis de inspecionar.

### Estratégia de erro segura

O handler de erro é instalado antes da configuração da aplicação.

| Comportamento | `development` | `staging` | `production` |
| --- | --- | --- | --- |
| Exibe erros | sim | não | não |
| Detalhes na resposta | sim | não | não |
| Trace no log | `5xx` | todos | `5xx` |

`HttpException` carrega status `400`–`599` e headers validados. Respostas `5xx` incluem `X-Error-Id`; logs incluem path, query redigida, IP do cliente e user agent.

O corpo é renderizado por `ErrorRenderer`. A aplicação pode configurar `error.renderer` para uma classe que implemente `Sourcerer\Contract\Error\ErrorRendererInterface`.

`Fallback` é a última linha de defesa no FPM. Outros runtimes podem fornecer um `FatalEmitterInterface` próprio.

### Por que JSON no ambiente?

`env.json` é hierárquico e legível. O Base lê o arquivo com `file_get_contents()` e `json_decode()`, nunca com `include`, então o ambiente não executa PHP.

### Ambiente estrito, aplicação configurável

`env()` falha em valores ausentes porque isso normalmente é erro de deploy. `config()` aceita padrões explícitos porque configuração de aplicação frequentemente tem fallback seguro.

### Modelo FPM

O Base tem entrypoint e fallback focados em FPM. `Kernel::create()` devolve uma instância nova; o entrypoint FPM a usa por requisição e chama `terminate()` no `finally`.

Runtimes long-running precisam fornecer adaptadores próprios de request/response e fatal emitter; o kernel não impõe mais um singleton.

---

## 🤝 Contribuições

Contribuições são bem-vindas. Abra issues ou envie pull requests.

<br>

[<img src="https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png" width="170"/>](https://www.buymeacoffee.com/stougeiro)
