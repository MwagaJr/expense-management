<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;

/** Records every create, update and delete, with the values before and after. */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($m) => $m->audit('created', [], $m->auditable($m->getAttributes())));
        static::updated(function ($m) {
            $new = $m->auditable($m->getChanges());
            if ($new !== []) {
                $m->audit('updated', array_intersect_key($m->auditable($m->getPrevious()), $new), $new);
            }
        });
        static::deleted(fn ($m) => $m->audit('deleted', $m->auditable($m->getAttributes()), []));
    }

    protected function audit(string $event, array $old, array $new): void
    {
        app(AuditLogger::class)->log(str(class_basename($this))->snake().'.'.$event, $this, $old, $new);
    }

    protected function auditable(array $values): array
    {
        return array_diff_key($values, array_flip(['password', 'remember_token', 'created_at', 'updated_at', 'path', 'preview_path', ...$this->unaudited()]));
    }

    /** @return list<string> columns that are bookkeeping rather than somebody's action */
    protected function unaudited(): array
    {
        return [];
    }
}
