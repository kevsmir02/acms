<?php

namespace App\Contracts\Members;

use App\Events\MemberClassificationOrDesignationChanged;

interface MemberClassificationChangeHook
{
    public function handle(MemberClassificationOrDesignationChanged $event): void;
}
