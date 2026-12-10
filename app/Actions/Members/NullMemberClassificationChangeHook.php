<?php

namespace App\Actions\Members;

use App\Contracts\Members\MemberClassificationChangeHook;
use App\Events\MemberClassificationOrDesignationChanged;

class NullMemberClassificationChangeHook implements MemberClassificationChangeHook
{
    public function handle(MemberClassificationOrDesignationChanged $event): void {}
}
