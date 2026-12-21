# JF-027 · MVP de nutrición personal

Desde Nutrición, añade alimentos con los datos de su etiqueta por 100 g, 100 ml o porción. Puedes reutilizarlos en desayuno, almuerzo, cena, snacks u otras comidas. El diario admite días anteriores, cantidades decimales con coma o punto, correcciones y eliminación de registros. El acceso es individual, también para usuarios vinculados mediante Coaching.

## Qué se almacena

- El catálogo guarda energía en kcal y proteínas, carbohidratos y grasas en gramos. El diario usa la cantidad consumida para calcular la parte proporcional y conserva una copia de la etiqueta. Editar la cantidad de un consumo existente conserva esa etiqueta. Cambiar el alimento toma la etiqueta del nuevo. Archivar el alimento conserva los registros anteriores.
- El agua se registra en mililitros. Puedes registrar varias tomas y corregir o eliminar cada una. El agua se suma por separado.
- Las metas son opcionales y las introduce el usuario. Los cambios se aplican desde el día actual de la cuenta. La consulta de días anteriores usa las metas vigentes en esas fechas. Si dejas una meta en blanco, el diario sigue registrando esa métrica.
- Los cálculos mantienen tres decimales. El total diario suma las cantidades calculadas para cada consumo.

La primera entrega usa datos manuales. Recetas, búsqueda en bases externas, escáner, planes nutricionales profesionales y recomendaciones quedan para otras etapas.

## Pruebas

`php artisan test tests/Feature/NutritionTest.php` cubre gramos, mililitros y porciones, etiquetas guardadas, agua, metas, validación y acceso entre cuentas. Después de compilar, `npm run test:browser` incluye el diario móvil con un alimento, agua, metas e historial.
