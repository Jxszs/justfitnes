# JF-032 · Diccionario anatómico de entrenamiento

En **Ejercicios → Diccionario anatómico** se puede buscar por grupo, músculo, porción y términos de gimnasio, sin distinguir tildes. En **Editar → Opciones avanzadas → Músculos y subdivisiones**, cada selección concreta un grupo ya asignado. La selección es opcional. Un músculo completo y una parte suya son opciones excluyentes. Pueden seleccionarse varias partes hermanas. El catálogo y la rutina muestran sus nombres junto al mapa general.

## Cómo leer los datos

Los 23 grupos organizan 154 entradas de músculo o familia y 109 subdivisiones. No equivalen a 263 músculos distintos. Se incluyen familias como interóseos, multífidos y lumbricales, sin duplicar los lados del cuerpo. Cuerpo completo mantiene su uso general y no representa un músculo. Esta edición cubre el aparato locomotor de interés para el entrenamiento, sin pretender incluir todas las variantes individuales, músculos de la expresión facial, oculares o viscerales.

La clasificación es práctica. Por ejemplo, glúteo medio y menor se encuentran por la función de abducción y pertenecen al grupo Glúteos. Los nombres de gimnasio superior, medio e inferior del pectoral mayor se usan como aproximaciones a sus porciones clavicular, esternocostal y abdominal. La porción abdominal es variable. No se infiere aislamiento, activación ni un porcentaje de trabajo. Se mantienen separados los grupos, los músculos y sus regiones.

La función principal, secundaria o estabilizadora pertenece a la relación con el grupo. Las partes seleccionadas heredan esa función. Los perfiles específicos por variante y la biblioteca global corresponden a fases posteriores. No se sobrescribieron asociaciones antiguas ni se asignaron subdivisiones por coincidencia del nombre.

## Trazabilidad y mantenimiento

El archivo versionado `database/data/anatomy-v1.json` alimenta la migración de JF-032. Cada sección conserva una referencia de consulta, términos de búsqueda y una zona gráfica si existe. Los nombres en español y las agrupaciones son propios de JustFit. La referencia por sección orienta la consulta, sin certificar por sí sola cada entrada. Para nuevas versiones añadir una migración incremental conservando identificadores y vínculos. No editar los datos históricos a posteriori.

La tabla `exercise_anatomy` vincula selecciones al ejercicio privado. Los clientes que omitan el campo mantienen los detalles de los grupos vigentes. Una lista vacía los borra. Las propuestas de entrenador conservan los detalles al crear una copia nueva, sin reemplazar un ejercicio que ya existe. La reversión de la migración bloquea la eliminación cuando hay referencias activas.

La figura continúa representando zonas generales. Las porciones se muestran con texto y algunas regiones profundas o sin trazado propio se consultan solo por nombre. JF-033 ampliará los trazados.

## Referencias complementarias

- [Terminologia Anatomica, segunda edición, parte 2, FIPAT](https://fipat.library.dal.ca/wp-content/uploads/2020/09/FIPAT-TA2-Part-2.pdf) para nomenclatura y jerarquía.
- [Pectoral mayor, Elsevier](https://www.elsevier.com/resources/anatomy/muscular-system/muscles-of-upper-limb/pectoralis-major-muscle/18194), [deltoides, Cleveland Clinic](https://my.clevelandclinic.org/health/body/21875-deltoid-muscles) y [tríceps braquial, NCBI Bookshelf](https://www.ncbi.nlm.nih.gov/books/NBK536996/).
- [Trapecio](https://www.kenhub.com/en/library/anatomy/trapezius-muscle), [dorso profundo](https://www.kenhub.com/en/library/anatomy/intrinsic-back-muscles), [antebrazo](https://www.kenhub.com/en/library/anatomy/elbow-and-forearm) y [serrato anterior](https://www.kenhub.com/en/library/anatomy/serratus-anterior-muscle).
- [Cuádriceps](https://www.kenhub.com/en/library/anatomy/the-quadriceps-femoris-muscle), [aductor mayor](https://www.kenhub.com/en/library/anatomy/adductor-magnus) y [suelo pélvico](https://www.kenhub.com/en/library/anatomy/levator-ani).
