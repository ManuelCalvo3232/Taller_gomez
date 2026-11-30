<?php                                                                 // abre el bloque de código PHP

// Campos de vehículo para "Pedir turno" y "Mis vehículos".
// public/assets/vehiculo.js arma las listas de marca y modelo a partir del catálogo.
function campos_vehiculo(int $anioMax): void                        // dibuja los campos del formulario de vehículo (no devuelve nada)
{                                                                   // inicio de campos_vehiculo
    ?>
    <!-- Bloque de tipo: auto o moto -->
    <fieldset class="tipo completo">                                <!-- agrupa los botones de tipo de vehículo -->
        <legend>Tipo de vehículo</legend>                           <!-- título del grupo -->
        <label><input type="radio" name="tipo" value="auto"> Auto</label>  <!-- opción auto -->
        <label><input type="radio" name="tipo" value="moto"> Moto</label>  <!-- opción moto -->
    </fieldset>                                                     <!-- cierra el grupo de tipo -->

    <!-- Patente: el texto de ayuda lo completa vehiculo.js -->
    <label class="campo">                                           <!-- campo de patente -->
        Patente
        <input type="text" name="patente" maxlength="10" placeholder="AB123CD">  <!-- entrada de texto con límite de 10 caracteres -->
        <small id="ayuda-patente"></small>                          <!-- texto de ayuda para la patente -->
    </label>                                                        <!-- cierra el campo de patente -->

    <!-- Marca: la lista la carga vehiculo.js; "Otra marca" muestra el campo de texto -->
    <label class="campo">                                           <!-- campo de marca -->
        Marca
        <select name="marca_id"></select>                           <!-- lista de marcas (se llena con JavaScript) -->
    </label>                                                        <!-- cierra el campo de marca -->
    <label class="campo" data-wrap="marca-otra" hidden>             <!-- campo para escribir la marca, oculto al principio -->
        Otra marca
        <input type="text" name="marca_otra" maxlength="60" placeholder="Escribí la marca">  <!-- texto de la marca libre -->
    </label>                                                        <!-- cierra el campo de marca libre -->

    <!-- Modelo: la lista depende de la marca y del tipo -->
    <label class="campo" data-wrap="modelo">                        <!-- campo de modelo -->
        Modelo
        <select name="modelo_id"></select>                          <!-- lista de modelos (se llena con JavaScript) -->
    </label>                                                        <!-- cierra el campo de modelo -->
    <label class="campo" data-wrap="modelo-otro" hidden>            <!-- campo para escribir el modelo, oculto al principio -->
        Otro modelo (especificar)
        <input type="text" name="modelo_otro" maxlength="80" placeholder="Ej: Gol Trend 1.6 2015">  <!-- texto del modelo libre -->
    </label>                                                        <!-- cierra el campo de modelo libre -->

    <!-- Cilindrada: solo se muestra para motos -->
    <label class="campo" data-solo="moto">                          <!-- campo de cilindrada, visible solo para motos -->
        Cilindrada (cc)
        <input type="number" name="cilindrada" min="50" max="3000"> <!-- número entre 50 y 3000 cc -->
    </label>                                                        <!-- cierra el campo de cilindrada -->

    <!-- Año: el máximo lo recibe la función desde el PHP -->
    <label class="campo">                                           <!-- campo de año -->
        Año
        <input type="number" name="anio" min="1950" max="<?= $anioMax ?>">  <!-- número entre 1950 y el año máximo recibido -->
    </label>                                                        <!-- cierra el campo de año -->

    <!-- Kilómetros -->
    <label class="campo">                                           <!-- campo de kilómetros -->
        Kilómetros
        <input type="number" name="kilometros" min="0">             <!-- número mayor o igual a 0 -->
    </label>                                                        <!-- cierra el campo de kilómetros -->
    <?php
}                                                                   // fin de campos_vehiculo
