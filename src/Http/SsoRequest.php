<?php

namespace WindingDuke77\DutcPanel\Http;

use App\Http\Requests\Api\Application\ApplicationApiRequest;
use App\Services\Acl\Api\AdminAcl;

/** Needs an Application API key with write access to "dutc_sso". */
class SsoRequest extends ApplicationApiRequest
{
    protected ?string $resource = 'dutc_sso';

    protected int $permission = AdminAcl::WRITE;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user' => ['required_without_all:email,external_id', 'integer'],
            'email' => ['required_without_all:user,external_id', 'email'],
            'external_id' => ['required_without_all:user,email', 'string', 'max:191'],
            // A path inside the panel only, never another site.
            'redirect' => ['nullable', 'string', 'max:191', 'regex:~^/(?!/)[A-Za-z0-9/_.\-?=&%]*$~'],
        ];
    }
}
