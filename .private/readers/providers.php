<?php
declare(strict_types=1);

/** Nenhum destes contratos envia mensagens por si só. Não há transportador falso. */
interface EjnMessageProvider {
    /** Nome do operador efetivamente contratado e exibido no aviso de privacidade. */
    public function name(): string;
    /** Só true depois de credenciais, domínio/número, limites e callbacks homologados. */
    public function ready(): bool;
    /**
     * Enviar a UM destinatário. $message contém subject/html/text, headers e key.
     * O adaptador deve usar key como idempotência quando o serviço a suportar.
     * Retornos: accepted + id; retry (comprovadamente não aceito); failed;
     * unknown (timeout/resposta incerta). Nunca converter timeout em retry.
     */
    public function send(string $recipient, array $message): array;
    /**
     * Verificar autenticidade antes de interpretar o callback do provedor real.
     * null = inválido. Nunca aceitar JSON sem assinatura/autenticação oficial.
     * Eventos normalizados: id, message_id, type (delivered/bounced/complained/
     * failed); ou id, type=inbound, from E.164 e text (WhatsApp).
     * O contrato deve também verificar timestamps/replay conforme o provedor.
     */
    public function webhook(string $body, array $headers): ?array;
}
interface EjnEmailProvider extends EjnMessageProvider {}
interface EjnRateLimitedProvider {
    /** Reserva uma tentativa dentro de uma transação. null = reservada; string = próxima janela UTC. */
    public function reserveSend(): ?string;
}
interface EjnWebhookVerification {
    /** Verificar o token/segredo do provedor e retornar só o desafio autenticado. */
    public function verifyChallenge(array $query,array $headers): ?string;
}
interface EjnWhatsAppProvider extends EjnMessageProvider {
    /** Link wa.me oficial com texto de confirmação; não confirma sozinho. */
    public function confirmationLink(string $challenge): string;
}

function r_provider(string $channel): ?EjnMessageProvider {
    $provider=r_configured_provider($channel);
    return $provider && $provider->ready() ? $provider : null;
}
function r_configured_provider(string $channel): ?EjnMessageProvider {
    if($channel!=='email')return null; // Distribuição por WhatsApp retirada desta versão.
    $provider=r_config()[$channel.'_provider'] ?? null;
    if ($channel==='email' && !$provider instanceof EjnEmailProvider) return null;
    if ($channel==='whatsapp' && !$provider instanceof EjnWhatsAppProvider) return null;
    return $provider;
}
