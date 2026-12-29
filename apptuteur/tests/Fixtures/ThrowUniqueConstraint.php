<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;

final class ThrowUniqueConstraint
{
    public function prePersist(PrePersistEventArgs $args): void
    {
        $this->lever();
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $this->lever();
    }

    private function lever(): void
    {
        $driverException = new class('Violation unique simulée') extends \Exception implements DriverException {
            public function getSQLState(): ?string
            {
                return '23000';
            }
        };

        throw new UniqueConstraintViolationException($driverException, null);
    }
}
