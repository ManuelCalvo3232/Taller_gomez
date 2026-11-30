<?php
                                                        // abre el bloque de código PHP

// Entrada del sitio: el panel pide sesión y, si no hay, redirige al login
header('Location: panel');                              // envía al navegador a la página panel
exit;                                                   // corta la ejecución para que no se siga procesando
