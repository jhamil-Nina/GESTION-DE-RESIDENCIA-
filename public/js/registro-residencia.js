document.addEventListener('DOMContentLoaded', function () {
    const usuario = document.querySelector('[name="user_id"]');
    const categoriaNombre = document.getElementById('categoria_nombre');
    const categoriaId = document.getElementById('categoria_id');

    function actualizarCategoria() {
        const opcion = usuario.selectedOptions[0];
        categoriaNombre.value = opcion?.dataset.categoria ?? '';
        categoriaId.value = opcion?.dataset.categoriaId ?? '';
    }

    // Actualiza la categoría al cambiar el usuario y al cargar la página.

    usuario.addEventListener('change', actualizarCategoria);
    actualizarCategoria();

    // Actualiza las opciones de tipo y habitación al cambiar la residencia o el tipo, y al cargar la página.

    const residencia = document.getElementById('residencia_id');
    const tipo = document.getElementById('tipo_habitacion_id');
    const habitaciones = document.getElementById('habitacion_id');
    const opciones = Array.from(habitaciones.options).filter(opcion => opcion.value);
    const habitacionAnterior = opciones.find(opcion => opcion.value === habitaciones.value);

    function actualizarHabitaciones(habitacionSeleccionada = '') {
        const coincidencias = opciones.filter(opcion =>
            opcion.dataset.residencia === residencia.value && opcion.dataset.tipo === tipo.value
        );

        const mensaje = tipo.value ? 'Seleccione una habitación' : 'Seleccione primero un tipo';
        habitaciones.replaceChildren(new Option(mensaje, ''), ...coincidencias);
        habitaciones.disabled = coincidencias.length === 0;
        habitaciones.value = coincidencias.some(opcion => opcion.value === habitacionSeleccionada)
            ? habitacionSeleccionada
            : '';
        habitaciones.dispatchEvent(new Event('change'));
    }

    function actualizarTipos(tipoSeleccionado = '', habitacionSeleccionada = '') {
        const tipos = new Map();
        for (const opcion of opciones) {
            if (opcion.dataset.residencia === residencia.value) {
                tipos.set(opcion.dataset.tipo, opcion.dataset.nombreTipo);
            }
        }

        let mensaje = 'Seleccione primero una residencia';
        if (residencia.value) {
            mensaje = tipos.size ? 'Seleccione un tipo' : 'Esta residencia no tiene habitaciones';
        }
        tipo.replaceChildren(new Option(mensaje, ''));
        for (const [id, nombre] of tipos) {
            tipo.add(new Option(nombre, id));
        }
        tipo.disabled = tipos.size === 0;
        tipo.value = tipos.has(tipoSeleccionado) ? tipoSeleccionado : '';
        actualizarHabitaciones(habitacionSeleccionada);
    }

    residencia.addEventListener('change', () => actualizarTipos());
    tipo.addEventListener('change', () => actualizarHabitaciones());

    const fechaIngreso = document.getElementById('fecha_ingreso');
    const cantidadMeses = document.getElementById('cantidad_meses');

    const precioMensual = document.getElementById('precio_mensual');
    const mesesResumen = document.getElementById('meses_resumen');
    const montoTotal = document.getElementById('monto_total');
    const fechaFin = document.getElementById('fecha_fin_calculada');

    function calcular() {
        const opcion = habitaciones.selectedOptions[0];
        const precio = Number(opcion?.dataset.precio || 0);
        const meses = Number(cantidadMeses.value);

        precioMensual.textContent = precio.toFixed(2);
        mesesResumen.textContent = meses > 0 ? meses : '—';

        const mesesValidos = Number.isSafeInteger(meses) && meses >= 1;

        montoTotal.textContent = mesesValidos
            ? (precio * meses).toFixed(2)
            : '0.00';

        fechaFin.textContent = '—';

        if (fechaIngreso.value && mesesValidos) {
            const [anio, mes, dia] = fechaIngreso.value.split('-').map(Number);

            // Avanzar meses y ajustar al último día válido
            const destino = new Date(Date.UTC(anio, mes - 1 + meses, 1));
            const ultimoDia = new Date(Date.UTC(
                destino.getUTCFullYear(),
                destino.getUTCMonth() + 1,
                0
            )).getUTCDate();

            destino.setUTCDate(Math.min(dia, ultimoDia));

            fechaFin.textContent = destino.toLocaleDateString('es-BO', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                timeZone: 'UTC'
            });
        }
    }

    habitaciones.addEventListener('change', calcular);
    fechaIngreso.addEventListener('change', calcular);
    cantidadMeses.addEventListener('input', calcular);

    // Restaura residencia y tipo a partir de la habitación tras un error de validación.
    if (habitacionAnterior) {
        residencia.value = habitacionAnterior.dataset.residencia;
    }
    actualizarTipos(habitacionAnterior?.dataset.tipo, habitacionAnterior?.value);
});
