<?php

declare(strict_types=1);

/*
 * This file is part of the "php-outbound" Composer package.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\OutboundPetstore\Api;

use KonradMichalik\Outbound\Attribute\{Body, Cache, Delete, Get, Header, InvalidatesCache, OnStatus, Post, Put, Query, Resource, Sensitive};
use KonradMichalik\Outbound\Value\Deferred;
use KonradMichalik\OutboundPetstore\Dto\{PetDto, PetStatus};

/**
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
#[Resource('/pet')]
interface PetApi extends PetstoreApi
{
    #[Get('/{petId}')]
    #[Cache(lifetime: 60, tags: ['petstore_pet_{petId}'], staleOnError: 300)]
    #[OnStatus(404, returns: null)]
    public function find(int $petId): ?PetDto;

    /** @return Deferred<PetDto> */
    #[Get('/{petId}')]
    public function findLater(int $petId): Deferred;

    /** @return list<PetDto> */
    #[Get('/findByStatus')]
    #[Cache(lifetime: 30, tags: ['petstore_pets'])]
    public function findByStatus(#[Query] PetStatus $status = PetStatus::Available): array;

    /**
     * @param list<string> $tags
     *
     * @return list<PetDto>
     */
    #[Get('/findByTags')]
    public function findByTags(#[Query] array $tags): array;

    #[Post]
    #[InvalidatesCache(tags: ['petstore_pets'])]
    public function add(#[Body] PetDto $pet): PetDto;

    #[Put]
    #[InvalidatesCache(tags: ['petstore_pets'])]
    public function update(#[Body] PetDto $pet): PetDto;

    #[Delete('/{petId}')]
    #[InvalidatesCache(tags: ['petstore_pet_{petId}', 'petstore_pets'])]
    public function delete(int $petId, #[Header('api_key')] #[Sensitive] ?string $apiKey = null): void;
}
