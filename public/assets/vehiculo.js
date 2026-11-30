// Marca y modelo de vehículo, compartido por "Pedir turno" y "Mis vehículos".                         // explica para qué sirve este archivo
// El catálogo llega desde el servidor. Las listas se arman según el tipo y la marca elegidos.        // explica de dónde salen los datos
window.Vehiculo = (() => {                                          // crea el objeto global Vehiculo con una función que se ejecuta sola
    const AYUDA = {                                                 // textos de ayuda según el tipo de vehículo
        auto: 'Auto: AB123CD o ABC123',                             // ejemplos de patente para autos
        moto: 'Moto: A123BCD o 123BCD',                             // ejemplos de patente para motos
    };                                                              // fin de los textos de ayuda

    function iniciar(form, catalogo, inicial = {}) {                // arranca el formulario: recibe el formulario, el catálogo y los valores iniciales
        const q = (selector) => form.querySelector(selector);       // atajo para buscar un elemento dentro del formulario
        const marcaSel = q('[name="marca_id"]');                    // selector de marca
        const modeloSel = q('[name="modelo_id"]');                  // selector de modelo
        const wrapModelo = q('[data-wrap="modelo"]');               // bloque que contiene el selector de modelo
        const wrapMarcaOtra = q('[data-wrap="marca-otra"]');        // bloque del campo de marca libre
        const wrapModeloOtro = q('[data-wrap="modelo-otro"]');      // bloque del campo de modelo libre
        const ayuda = q('#ayuda-patente');                          // lugar donde se muestra el texto de ayuda de la patente

        const tipoActual = () => form.querySelector('input[name="tipo"]:checked').value;  // devuelve el tipo elegido (auto o moto)

        function opcion(valor, texto) {                             // crea una opción de selector con su valor y su texto
            const o = document.createElement('option');             // crea el elemento option
            o.value = valor;                                        // le pone el valor
            o.textContent = texto;                                  // le pone el texto visible
            return o;                                               // devuelve la opción armada
        }                                                           // fin de opcion

        // Solo se ofrecen las marcas que tienen modelos del tipo elegido
        function llenarMarcas(seleccion) {                          // llena el selector de marcas; recibe la marca a dejar elegida
            const tipo = tipoActual();                              // tipo elegido en este momento
            const conModelo = new Set(catalogo.modelos.filter((m) => m.tipo === tipo).map((m) => m.marca));  // conjunto de ids de marca que tienen modelos de ese tipo
            marcaSel.innerHTML = '';                                // vacía el selector de marcas
            marcaSel.appendChild(opcion('', 'Elegí una marca'));    // agrega la opción vacía de inicio
            catalogo.marcas                                         // recorre el catálogo de marcas
                .filter((m) => conModelo.has(m.id))                 // deja solo las marcas que tienen modelos de ese tipo
                .forEach((m) => marcaSel.appendChild(opcion(String(m.id), m.nombre)));  // agrega cada marca al selector
            marcaSel.appendChild(opcion('otra', 'Otra marca'));     // agrega la opción para marca libre
            marcaSel.value = seleccion;                             // deja elegida la marca pedida
        }                                                           // fin de llenarMarcas

        function llenarModelos(seleccion) {                         // llena el selector de modelos; recibe el modelo a dejar elegido
            const marca = marcaSel.value;                           // marca elegida en este momento
            const tipo = tipoActual();                              // tipo elegido en este momento
            modeloSel.innerHTML = '';                               // vacía el selector de modelos
            modeloSel.appendChild(opcion('', 'Elegí un modelo'));   // agrega la opción vacía de inicio
            if (marca && marca !== 'otra') {                        // si hay una marca del catálogo elegida (no vacía ni "otra")
                catalogo.modelos                                    // recorre el catálogo de modelos
                    .filter((m) => m.marca === Number(marca) && m.tipo === tipo)  // deja los modelos de esa marca y ese tipo
                    .forEach((m) => modeloSel.appendChild(opcion(String(m.id), m.nombre)));  // agrega cada modelo al selector
            }                                                       // fin del if
            modeloSel.appendChild(opcion('otro', 'Otro modelo (especificar)'));  // agrega la opción para modelo libre
            modeloSel.value = seleccion;                            // deja elegido el modelo pedido
        }                                                           // fin de llenarModelos

        // Muestra u oculta los campos libres según lo elegido
        function refrescar() {                                      // actualiza qué campos se ven según las elecciones
            const marcaEsOtra = marcaSel.value === 'otra';          // verdadero si eligió "Otra marca"
            if (marcaEsOtra) {                                      // si eligió marca libre
                modeloSel.value = 'otro';                           // el modelo también pasa a libre
            }                                                       // fin del if
            wrapMarcaOtra.hidden = !marcaEsOtra;                    // muestra el campo de marca libre solo si eligió "Otra marca"
            wrapModelo.hidden = marcaEsOtra;                        // oculta el selector de modelo si la marca es libre
            wrapModeloOtro.hidden = !(marcaEsOtra || modeloSel.value === 'otro');  // muestra el campo de modelo libre si corresponde
            ayuda.textContent = AYUDA[tipoActual()];                // cambia el texto de ayuda según el tipo
            form.querySelectorAll('[data-solo]').forEach((bloque) => {  // recorre los bloques que dependen del tipo
                bloque.hidden = bloque.dataset.solo !== tipoActual();  // oculta el bloque si no corresponde al tipo elegido
            });                                                     // fin del recorrido
        }                                                           // fin de refrescar

        function alCambiarTipo() {                                  // se ejecuta cuando cambia el tipo de vehículo
            llenarMarcas('');                                       // vuelve a llenar marcas, sin elegir ninguna
            llenarModelos('');                                      // vuelve a llenar modelos, sin elegir ninguno
            refrescar();                                            // actualiza los campos visibles
        }                                                           // fin de alCambiarTipo

        form.querySelectorAll('input[name="tipo"]').forEach((radio) => {  // recorre los botones de tipo
            radio.addEventListener('change', alCambiarTipo);        // al cambiar el tipo, vuelve a armar las listas
        });                                                         // fin del recorrido
        marcaSel.addEventListener('change', () => {                 // al cambiar la marca
            llenarModelos('');                                      // vuelve a llenar modelos para esa marca
            refrescar();                                            // actualiza los campos visibles
        });                                                         // fin del listener de marca
        modeloSel.addEventListener('change', refrescar);            // al cambiar el modelo, actualiza los campos visibles

        // Carga un vehículo (inicial o guardado) en el formulario
        function aplicar(v) {                                       // completa el formulario con los datos de un vehículo
            const tipo = v.tipo === 'moto' ? 'moto' : 'auto';       // si el dato dice moto, es moto; si no, auto
            form.querySelector(`input[name="tipo"][value="${tipo}"]`).checked = true;  // marca el botón de ese tipo
            llenarMarcas(v.marca_id ?? '');                         // llena marcas y deja elegida la del vehículo
            llenarModelos(v.modelo_id ?? '');                       // llena modelos y deja elegido el del vehículo
            ['patente', 'marca_otra', 'modelo_otro', 'anio', 'kilometros', 'cilindrada'].forEach((campo) => {  // recorre los campos de texto y numéricos
                const input = q(`[name="${campo}"]`);               // busca el campo en el formulario
                if (input) {                                        // si el campo existe
                    input.value = v[campo] ?? '';                   // le pone el valor del vehículo, o vacío si no tiene
                }                                                   // fin del if
            });                                                     // fin del recorrido
            refrescar();                                            // actualiza los campos visibles
        }                                                           // fin de aplicar

        aplicar(inicial);                                           // carga los valores iniciales al arrancar
        return { aplicar };                                         // devuelve la función aplicar para usarla desde fuera
    }                                                               // fin de iniciar

    return { iniciar };                                             // expone solo la función iniciar
})();                                                               // fin de la función que se ejecuta sola
