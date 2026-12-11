<?php

namespace App\Http\Resources\Common\Chat;

use App\Http\Resources\BaseResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ConversationResource extends BaseResource
{
    private ?int $viewerInfoId = null;

    /** The conversation as one party (a user_infos id) sees it. */
    public static function forViewer(mixed $conversation, mixed $viewerInfoId): static
    {
        $resource = new static($conversation);
        $resource->viewerInfoId = (int) $viewerInfoId;

        return $resource;
    }

    /** A list of conversations as one party sees them. */
    public static function collectionForViewer(mixed $conversations, mixed $viewerInfoId): AnonymousResourceCollection
    {
        $collection = static::collection($conversations);
        $collection->collection->each(fn (self $resource) => $resource->viewerInfoId = (int) $viewerInfoId);

        return $collection;
    }

    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'id' => $this->resource->id,
            'sender_type' => $this->resource->sender_type,
            'receiver_type' => $this->resource->receiver_type,
            'unread_message_count' => $this->unreadCount(),
            'last_message_time' => $this->resource->last_message_time,
            'sender' => $this->party('sender'),
            'receiver' => $this->party('receiver'),
            'last_message' => $this->resource->relationLoaded('last_message') && $this->resource->getRelation('last_message')
                ? new MessageResource($this->resource->getRelation('last_message'))
                : null,
        ]);
    }

    /**
     * The thread keeps one counter for both parties, and it belongs to whoever did not send the
     * last message: the sender has nothing new to read, so for them it is 0. Same rule as
     * ConversationService::clearUnread() and its unread filter.
     */
    private function unreadCount(): int
    {
        $count = (int) $this->resource->unread_message_count;
        $last = $this->resource->relationLoaded('last_message') ? $this->resource->getRelation('last_message') : null;

        return $this->viewerInfoId !== null && $last && (int) $last->sender_id === $this->viewerInfoId ? 0 : $count;
    }

    private function party(string $relation): mixed
    {
        if (! $this->resource->relationLoaded($relation)) {
            return null;
        }

        $party = $this->resource->getRelation($relation);

        return $party ? new ChatUserResource($party) : null;
    }
}
