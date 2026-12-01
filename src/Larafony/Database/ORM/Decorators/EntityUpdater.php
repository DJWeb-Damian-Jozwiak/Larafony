<?php

declare(strict_types=1);

namespace Larafony\Framework\Database\ORM\Decorators;

use Larafony\Framework\Database\ORM\DB;
use Larafony\Framework\Database\ORM\Model;

class EntityUpdater
{
    public function __construct(private Model $model)
    {
    }

    public function update(): void
    {
        // Only what differs from the loaded row is written: untouched columns cannot overwrite a concurrent change
        $dirty = $this->model->observer->getDirtyProperties();
        unset($dirty[$this->model->primary_key_name]);

        if ($dirty === []) {
            return;
        }

        DB::table($this->model->table)
            ->where($this->model->primary_key_name, '=', $this->model->id)
            ->update($dirty);
    }
}
