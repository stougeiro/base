<?php declare(strict_types=1);

namespace Tests\Fixtures;

use Sourcerer\Contract\Http\ControllerAbstract;
use Sourcerer\Contract\Http\HttpMethod;
use Sourcerer\Contract\Http\HttpMethodInterface;
use STDW\Contract\Http\ResponseInterface;


class OkController extends ControllerAbstract
{
    /** @var list<HttpMethodInterface> */
    protected array $allowed = [HttpMethod::Get];


    public function get(): ResponseInterface
    {
        return $this->response->withBody('user:' . $this->request->getAttribute('id'));
    }
}
