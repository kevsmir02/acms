<?php

namespace App\Enums;

enum Permission: string
{
    case BrowseRoster = 'roster.view';
    case ManageClassifications = 'classifications.manage';
}
