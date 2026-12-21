# JF-028 · MVP de recuperación personal

En Recuperación puedes crear, editar o eliminar un registro por fecha. El diario admite **horas dormidas** con hasta dos decimales, calidad del sueño, energía, fatiga y una nota opcional de hasta 500 caracteres. Se puede guardar cualquiera de las cuatro medidas por separado. Para las horas, el formulario acepta coma o punto decimal. El sueño se anota en el día en que despiertas.

## Escalas e historial

- **Calidad del sueño y energía.** De 1 a 5. Las puntuaciones más altas indican mejor calidad o más energía.
- **Fatiga.** De 1 a 5. Una puntuación más alta indica mayor fatiga.
- **Resumen.** Las siete fechas terminan en el día seleccionado. Cada promedio indica cuántos días aportaron datos a esa medida. Los datos ausentes se excluyen y cero horas se conservan cuando se registran expresamente.
- **Privacidad y correcciones.** Solo el titular consulta y edita su diario. La fecha usa la zona de la cuenta o la del dispositivo si falta esa preferencia. Cada día tiene una sola entrada. Si una revisión cambió en otro dispositivo, JustFit pide recargar antes de volver a guardar.

Las horas de acostarse y despertar, el seguimiento de siestas, las comparaciones con rendimiento y las recomendaciones quedan fuera de esta primera entrega.

## Pruebas

`php artisan test tests/Feature/RecoveryTest.php` comprueba el período, los promedios, la zona horaria, las correcciones, la concurrencia y el acceso entre cuentas. Después de compilar, `npm run test:browser` incluye la entrada, edición y consulta del diario en un navegador con perfil móvil.
