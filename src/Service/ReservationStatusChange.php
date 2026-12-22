<?php

namespace App\Service;

/** Wynik próby zmiany statusu rezerwacji. */
enum ReservationStatusChange
{
    case Changed;
    case NotAllowed;
    case Collision;
}
