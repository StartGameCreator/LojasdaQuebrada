<?php

namespace App\Services\Erp;

use App\Services\Erp\Exceptions\ErpException;
use Illuminate\Support\Facades\Http;

/**
 * OAuth2 (authorization code) do Bling v3.
 *
 * No painel de desenvolvedor do Bling, cadastre como "Link de redirecionamento":
 *   {APP_URL}/api/erp/bling/callback
 * e coloque BLING_CLIENT_ID / BLING_CLIENT_SECRET no .env.
 */
class BlingOAuth
{
    public function configured(): bool
    {
        return filled(config('erp.bling.client_id')) && filled(config('erp.bling.client_secret'));
    }

    /** Tela de autorização do Bling (o lojista aprova o acesso). */
    public function authorizationUrl(string $state): string
    {
        return config('erp.bling.oauth_url').'/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => config('erp.bling.client_id'),
            'state' => $state,
        ]);
    }

    /**
     * Troca o código de autorização pelos tokens.
     *
     * @return array{access_token: string, refresh_token: string, expires_at: int}
     */
    public function exchange(string $code): array
    {
        $response = Http::asForm()
            ->withBasicAuth(config('erp.bling.client_id'), config('erp.bling.client_secret'))
            ->timeout(30)
            ->post(config('erp.bling.oauth_url').'/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
            ]);

        if ($response->failed() || ! $response->json('access_token')) {
            throw ErpException::requestFailed('bling', $response->status(), $response->body());
        }

        return [
            'access_token' => $response->json('access_token'),
            'refresh_token' => $response->json('refresh_token'),
            'expires_at' => time() + (int) $response->json('expires_in', 21600),
        ];
    }
}
