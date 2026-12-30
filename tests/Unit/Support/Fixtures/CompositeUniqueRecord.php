<?php

declare(strict_types=1);

namespace PhalconKit\Tests\Unit\Support\Fixtures;

use PhalconKit\Filter\Validation;

/** Model with a composite unique key whose second field is commonly zero. */
final class CompositeUniqueRecord extends \PhalconKit\Mvc\Model
{
    public mixed $id = null;
    public mixed $email = null;
    public mixed $deleted = null;

    #[\Override]
    public function initialize(): void
    {
        $this->setSource('composite_unique');
    }

    /** Return the key so the check does not need a translation service. */
    #[\Override]
    public function _(string $translateKey, array $placeholders = []): string
    {
        return $translateKey;
    }

    public function validation(): bool
    {
        $validator = new Validation();
        $this->addUniquenessValidation($validator, ['email', 'deleted']);

        return $this->validate($validator);
    }
}
