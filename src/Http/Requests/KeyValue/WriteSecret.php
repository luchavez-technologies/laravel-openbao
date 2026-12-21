<?php

namespace LuchTech\OpenBao\Http\Requests\KeyValue;

use LuchTech\OpenBao\Http\Requests\OpenBaoRequest;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasJsonBody;
use SensitiveParameter;
use SensitiveParameterValue;

/**
 * @internal
 */
class WriteSecret extends OpenBaoRequest implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    private SensitiveParameterValue $data;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(public readonly string $mount, public readonly string $path, #[SensitiveParameter] array $data, public readonly ?int $cas = null)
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
        return array_filter([
            'data' => (object) $this->data->getValue(),
            'options' => $this->cas === null ? null : ['cas' => $this->cas],
        ], fn (mixed $value): bool => $value !== null);
    }
}
