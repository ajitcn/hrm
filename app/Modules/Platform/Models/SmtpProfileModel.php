<?php

namespace App\Modules\Platform\Models;

use CodeIgniter\Model;
use DomainException;

final class SmtpProfileModel extends Model
{
    protected $table = 'hr_platform_smtp';

    public function ready(): bool
    {
        return $this->db->tableExists($this->table);
    }

    public function current(): ?array
    {
        return $this->ready() ? $this->builder()->where('id', 1)->get()->getRowArray() : null;
    }

    public function store(array $values, int $revision): void
    {
        $values['revision'] = $revision + 1;
        if ($revision === 0) {
            $this->builder()->insert(['id' => 1] + $values);
            return;
        }
        $this->builder()->where(['id' => 1, 'revision' => $revision])->update($values);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('The SMTP settings changed. Reload the page before saving.');
        }
    }
}
