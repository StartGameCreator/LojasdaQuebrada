<?php

namespace App\Enums;

enum DeliveryMethod: string
{
    case Pickup = 'pickup';              // retirar na loja
    case LocalDelivery = 'local_delivery'; // entrega local do lojista
}
