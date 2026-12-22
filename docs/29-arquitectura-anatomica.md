# JF-031 · Arquitectura anatómica de JustFit

## Alcance aprobado

La biblioteca propia cubrirá familias de movimientos y sus variantes, sin un máximo de fichas. La interfaz ofrecerá una vista simple por grupo y otra detallada por músculo y región. Se incluirán ilustraciones de ejecución y animaciones cuando existan recursos autorizados. Se podrá elegir figura masculina o femenina.

## Datos y responsabilidades

- `muscle_groups` conserva los identificadores de los doce grupos y la opción de cuerpo completo. La vista simple se basa en estos grupos.
- `anatomy_nodes` identifica un músculo o región por slug. Una región apuntará a su músculo padre del mismo grupo. El importador debe validar nivel, ciclo y grupo antes de publicar. Una zona sin trazado diferenciado debe mostrarse por su grupo y describirse con texto.
- `library_exercises` contiene fichas globales por slug y revisión. Cada variante apunta a una ficha base mediante variant_of y tiene su propio perfil completo. Las revisiones publicadas se conservarán. Solo se ofrecerán fichas revisadas con published_at vigente. Los alias en español e inglés sirven para buscar. Los nombres ambiguos requieren selección explícita.
- `library_muscles` admite varios nodos por ficha y una función por nodo. Una asociación identifica participación cualitativa. No expresa porcentaje de activación ni volumen equivalente.
- `exercise_library_links` asocia cada copia privada con la revisión de origen. La propiedad se comprueba desde exercises.user_id. Los cambios personales nunca modifican la ficha compartida. Los ejercicios existentes mantienen identificadores, series y variantes. Una futura importación debe comprobar duplicados y pedir decisión antes de reemplazar asociaciones.
- Las fuentes de cada revisión deben registrar título, enlace, fecha de revisión y qué datos respaldan. Para cada recurso visual se documentarán autor, origen, licencia, atribución, modificaciones y permiso de uso comercial. Los mapas actuales adaptan react-native-body-highlighter 3.2.0 bajo licencia MIT conservada junto al código. La app sirve estos recursos localmente.

## Entregado en JF-031

La migración crea cuatro tablas vacías. El catálogo personal ya permite varios principales, secundarios y estabilizadores desde Opciones avanzadas. Los principales tienen igual rango. El orden de identificador determina cuál aparece en el primer selector al reabrir la ficha. La selección de figura es local al navegador. Los mapas de sesión muestran cada grupo una vez, priorizando principal, secundario y estabilizador en ese orden. La figura representa los grupos disponibles, sin inferir zonas profundas.

## Entregas siguientes

1. JF-032. Revisar el diccionario anatómico y poblar músculos y regiones con fuentes trazables.
2. JF-033. Completar el mapa interactivo y permitir el cambio entre vista simple y detallada.
3. JF-034 a JF-036. Publicar la biblioteca, búsqueda, asociaciones por variante, importación y personalización. Medir cobertura por familia, equipo, modalidad y músculo. Conservar el registro manual de movimientos sin ficha.
4. JF-037 a JF-040. Integrar rutinas y planificación, diferenciar trabajo programado y realizado, analizar frecuencia, proponer alternativas y auditar cobertura y derechos de los recursos.
