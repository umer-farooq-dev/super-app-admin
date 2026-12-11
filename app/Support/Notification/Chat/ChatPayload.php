<?php

namespace App\Support\Notification\Chat;

use App\Http\Resources\Common\Chat\MessageResource;

/**
 * What a chat frame carries.
 *
 * `message` is the same structure `MessageResource` returns from the chat
 * endpoints, so a client appends a broadcast message with the code it already
 * uses for a fetched page — no second shape to parse and keep in step.
 *
 * This is deliberately NOT the flat string dictionary NotificationPayload builds.
 * That one has to survive FCM, whose `data` map is string-to-string; this one
 * only ever travels over the socket, where the message can stay structured.
 */
class ChatPayload
{
    public static function data(mixed $conversationId, mixed $message): array
    {
        return [
            'conversation_id' => (string) $conversationId,
            // MessageResource carries no `id` — BaseResource::toArray() returns an
            // empty array and MessageResource never adds one, so the chat endpoints
            // do not expose it either. The id is surfaced here at frame level so a
            // client can drop the copy of its own message that it already rendered
            // from the POST response. Adding it to the resource would change every
            // chat endpoint's shape, so it stays out of `message`.
            'message_id' => (string) $message->id,
            // resolve(), not render(): it strips the conditional `order` key the
            // same way the chat endpoints do, so a broadcast message and a fetched
            // one are the same shape.
            'message' => (new MessageResource($message))->resolve(),
            'sent_at' => (string) (int) (microtime(true) * 1000),
        ];
    }
}
