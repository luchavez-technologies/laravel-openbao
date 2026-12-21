<?php

namespace LuchTech\OpenBao\Http\Requests\KeyValue;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\PendingRequest;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * @internal
 */
class PatchSecret extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::PATCH;

    private SensitiveParameterValue $data;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public readonly string $mount, public readonly string $path, #[SensitiveParameter] array $data)
    {
        $this->data = new SensitiveParameterValue($data);
    }

    /**
     * @internal for the test fake
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        /** @var array<string, mixed> $values */
        $values = $this->data->getValue();

        return $values;
    }

    public function resolveEndpoint(): string
    {
        return self::under($this->mount, 'data', $this->path);
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultBody(): array
    {
        return ['data' => (object) $this->data->getValue()];
    }

    /**
     * OpenBao answers 415 to a PATCH sent as plain JSON. This runs after the JSON body sets its header.
     */
    public function boot(PendingRequest $pendingRequest): void
    {
        $pendingRequest->headers()->add('Content-Type', 'application/merge-patch+json');
    }
}
