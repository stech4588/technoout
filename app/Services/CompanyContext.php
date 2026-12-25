<?php

namespace App\Services;

use Closure;

class CompanyContext
{
    private ?int $companyId = null;

    private ?int $branchId = null;

    public function branchId(): ?int
    {
        return $this->branchId;
    }

    public function id(): ?int
    {
        return $this->companyId;
    }

    public function run(int $companyId, Closure $action, ?int $branchId = null): mixed
    {
        $previous = $this->companyId;
        $previousBranch = $this->branchId;
        $this->companyId = $companyId;
        $this->branchId = $branchId;

        try {
            return $action();
        } finally {
            $this->companyId = $previous;
            $this->branchId = $previousBranch;
        }
    }
}
