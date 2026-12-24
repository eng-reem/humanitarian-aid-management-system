<?php

namespace App\Modules\Programmes\Enums;

enum Sector: string
{
    case FoodSecurity = 'food_security';
    case Wash = 'wash';
    case Cash = 'cash';
    case Health = 'health';
    case Shelter = 'shelter';
    case Protection = 'protection';
}
