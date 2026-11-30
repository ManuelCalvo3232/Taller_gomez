<?php                                                                 // abre el bloque de código PHP

// Reglas de negocio de los estados de un trabajo.
// Es la única fuente de verdad: las páginas y la API consultan acá, no escriben reglas propias.

const ESTADOS_TRABAJO = [                                           // lista de todos los estados posibles de un trabajo
    'recibido',                                                     // el auto llegó al taller
    'en_diagnostico',                                               // se está revisando el auto
    'presupuestado',                                                // ya se envió el presupuesto al cliente
    'aprobado',                                                     // el cliente aprobó el presupuesto
    'rechazado',                                                    // el cliente rechazó el presupuesto
    'en_reparacion',                                                // se está reparando
    'listo',                                                        // la reparación terminó
];                                                                  // cierra la lista de estados

// Desde cada estado, a cuáles se puede pasar
const TRANSICIONES_TRABAJO = [                                      // mapa de qué estado puede pasar a cuáles
    'recibido'       => ['en_diagnostico'],                         // desde recibido solo se puede pasar a en_diagnostico
    'en_diagnostico' => ['presupuestado'],                          // desde en_diagnostico solo a presupuestado
    'presupuestado'  => ['aprobado', 'rechazado'],                  // desde presupuestado a aprobado o rechazado
    'aprobado'       => ['en_reparacion', 'listo'],                 // desde aprobado a en_reparacion o listo
    'en_reparacion'  => ['listo'],                                  // desde en_reparacion solo a listo
    'rechazado'      => [],                                         // rechazado es final: no tiene salidas
    'listo'          => [],                                         // listo es final: no tiene salidas
];                                                                  // cierra el mapa de transiciones

function puede_pasar(string $desde, string $hacia): bool            // indica si el cambio de estado es válido
{                                                                   // inicio de puede_pasar
    return in_array($hacia, TRANSICIONES_TRABAJO[$desde] ?? [], true);  // verdadero si "hacia" está en las salidas de "desde" (o lista vacía si no existe)
}                                                                   // fin de puede_pasar

// Estados donde todavía se puede cargar un presupuesto nuevo
function admite_presupuesto(string $estado): bool                   // indica si se puede cargar presupuesto en ese estado
{                                                                   // inicio de admite_presupuesto
    return in_array($estado, ['en_diagnostico', 'presupuestado'], true);  // verdadero si está en diagnóstico o ya presupuestado
}                                                                   // fin de admite_presupuesto
