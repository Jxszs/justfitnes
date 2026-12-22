# JF-033 · Atlas muscular interactivo

En Ejercicios, abre el diccionario y elige un músculo o una subdivisión. Desde un ejercicio o una sesión de Rutinas, toca una zona del mapa, una etiqueta asignada o «Explorar mapa». Cambiar la selección del atlas sirve para consultar y conserva las asignaciones del ejercicio.

- Los modelos masculino y femenino muestran el frente y la espalda. La ampliación encuadra un lado y sigue la selección. Usa las listas y los botones para las zonas pequeñas o superpuestas.
- El verde indica la selección del atlas. En el mapa del ejercicio o sesión, el coral indica trabajo principal, el naranja secundario y el amarillo estabilización.
- «Ver grupos» simplifica los ejercicios con detalles asignados. Sin detalle, el mapa muestra una zona general o una proyección representativa. No se infieren subdivisiones ni porcentajes de activación.
- Los trazados son esquemas 2D sobre las siluetas existentes. Las líneas discontinuas proyectan estructuras profundas. El atlas incluye regiones funcionales y familias musculares, y no sirve para localizar inserciones con precisión clínica. Cada grupo enlaza su referencia.

## Cobertura y mantenimiento

El diccionario de JF-032 contiene 23 grupos, 154 músculos o familias y 109 subdivisiones. Los contornos de resources/js/lib/muscleContours.ts siguen el orden de parts en database/data/anatomy-v1.json. Al cambiar el orden hay que ajustar también los trazados y revisar su posición visualmente.

Con los recursos compilados, npm run test:browser recorre las 526 selecciones en Chrome a 360 px y comprueba el encuadre, la navegación y la vista previa del ejercicio. La prueba geométrica no valida la exactitud anatómica.
