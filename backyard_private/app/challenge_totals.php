<?php
declare(strict_types=1);

function challengeLoops(array $distances): int {
    return (int)floor(array_sum(array_map(static fn($m)=>max(0.0,(float)$m),$distances))/6706.0);
}
