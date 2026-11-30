// Horarios de atención: de 08:00 a 17:30, cada 30 minutos
export const HORARIOS = [];                                      // arreglo vacío que se llena con los horarios de turno
for (let h = 8; h < 18; h++) {                                   // recorre las horas desde 8 hasta 17 inclusive
  const hh = String(h).padStart(2, '0');                         // convierte la hora a texto de dos dígitos (ej: 08)
  HORARIOS.push(`${hh}:00`, `${hh}:30`);                         // agrega la media hora en punto y la y media de esa hora
}                                                                // fin del ciclo de horas

// Formato AAAA-MM-DD y que la fecha exista de verdad (no 2026-02-31)
export function fechaValida(fecha) {                             // función que valida una fecha en texto
  if (typeof fecha !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(fecha)) {  // si no es texto o no tiene el formato AAAA-MM-DD
    return false;                                                // la fecha no es válida
  }                                                              // fin de la validación de formato
  const d = new Date(`${fecha}T00:00:00Z`);                      // convierte el texto a fecha en UTC
  return !isNaN(d) && d.toISOString().slice(0, 10) === fecha;    // válida si la fecha se pudo crear y coincide con el texto original
}                                                                // fin de la función fechaValida
