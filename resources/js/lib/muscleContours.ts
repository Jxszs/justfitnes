// Coordinates are relative to the midline, positive toward the viewer's right.
// Each projected muscle has its own contour or a tapered band between landmarks.
export type Projection = { side: 0 | 1; deep: boolean; d: string };
function shape(side: 0 | 1, deep: boolean, d: string): Projection {
    return { side, deep, d };
}
const front = (d: string) => shape(0, false, d);
const back = (d: string) => shape(1, false, d);
const inner = (d: string) => shape(0, true, d);

function band(
    x: number,
    y: number,
    X: number,
    Y: number,
    width: number,
    side: 0 | 1 = 0,
    deep = true,
) {
    const l = Math.hypot(X - x, Y - y);
    const nx = ((y - Y) * width) / l,
        ny = ((X - x) * width) / l;
    const mx = (x + X) / 2,
        my = (y + Y) / 2;
    return shape(
        side,
        deep,
        `M${x} ${y} Q${mx + nx} ${my + ny} ${X} ${Y} Q${mx - nx} ${my - ny} ${x} ${y}Z`,
    );
}
const a = (x: number, y: number, X: number, Y: number, w: number) =>
    band(x, y, X, Y, w, 0, false);
const p = (x: number, y: number, X: number, Y: number, w: number) =>
    band(x, y, X, Y, w, 1, false);
const b = (x: number, y: number, X: number, Y: number, w: number) =>
    band(x, y, X, Y, w, 1);
const f = (x: number, y: number, X: number, Y: number, w: number) =>
    band(x, y, X, Y, w);
function serial(
    x: number,
    y: number,
    dx: number,
    dy: number,
    count: number,
    side: 0 | 1 = 1,
) {
    return shape(
        side,
        true,
        Array.from(
            { length: count },
            (_, i) =>
                band(x, y + i * dy, x + dx, y + (i + 1) * dy + 3, 6, side).d,
        ).join(' '),
    );
}
function rays(
    x: number,
    y: number,
    spacing: number,
    length: number,
    n: number,
    posterior = false,
) {
    return Array.from({ length: n }, (_, i) =>
        band(
            x - spacing * i,
            y,
            x + spacing * (n / 2 - i) * 0.45 - spacing * i,
            y + length,
            spacing * 0.72,
            posterior ? 1 : 0,
            true,
        ),
    );
}
export const contours: Record<string, Projection[]> = {
    'Pectoral mayor': [
        front('M6 339 Q24 306 71 321 Q96 325 110 362 Q53 349 6 367Z'),
        front('M6 369 Q55 349 110 363 L104 390 Q52 416 7 403Z'),
        front('M7 405 Q51 418 104 392 Q99 427 66 433 Q14 442 7 420Z'),
    ],
    'Pectoral menor': [inner('M99 325 Q84 370 43 434 L39 398 L33 375Z')],
    Subclavio: [f(12, 327, 89, 307, 11)],
    'Dorsal ancho': [
        back('M116 391 Q116 485 27 620 L12 554 L28 471 Q89 426 116 391Z'),
    ],
    Trapecio: [
        back('M3 229 Q34 264 135 318 L58 341 L3 324Z'),
        back('M3 325 L58 343 L102 336 L63 393 L3 400Z'),
        back('M3 402 L61 395 L4 478Z'),
    ],
    'Romboides mayor': [b(6, 351, 83, 405, 48)],
    'Romboides menor': [b(7, 326, 69, 359, 19)],
    'Elevador de la escápula': [b(26, 235, 78, 348, 17)],
    'Redondo mayor': [p(80, 405, 133, 387, 21)],
    Iliocostal: [
        b(28, 625, 64, 484, 21),
        b(64, 484, 57, 342, 17),
        b(57, 342, 32, 253, 10),
    ],
    Longísimo: [
        b(20, 610, 41, 338, 22),
        b(41, 338, 25, 249, 12),
        b(34, 305, 45, 208, 10),
    ],
    Espinoso: [
        b(10, 510, 12, 322, 12),
        b(12, 322, 10, 250, 8),
        b(11, 250, 14, 207, 8),
    ],
    Semiespinoso: [
        b(32, 453, 5, 317, 15),
        b(28, 351, 6, 249, 15),
        b(24, 294, 16, 211, 19),
    ],
    Multífidos: [
        serial(5, 244, 16, 14, 5),
        serial(5, 316, 20, 18, 10),
        serial(5, 501, 28, 23, 5),
    ],
    'Rotadores del dorso': [
        serial(5, 330, 18, 14, 11),
        serial(6, 320, 22, 28, 6),
    ],
    Interespinosos: [
        serial(4, 242, 0, 12, 6),
        serial(4, 320, 0, 16, 11),
        serial(4, 503, 0, 22, 5),
    ],
    Intertransversos: [
        serial(25, 244, 1, 13, 5),
        serial(27, 320, 1, 16, 11),
        serial(32, 505, 2, 21, 5),
    ],
    'Serrato posterior superior': [b(7, 301, 79, 378, 32)],
    'Serrato posterior inferior': [b(9, 552, 92, 480, 30)],
    Deltoides: [
        front('M82 312 Q110 295 127 309 Q150 341 152 394 Q111 366 82 312Z'),
        front('M128 308 Q179 310 167 390 L154 396 Q149 339 128 308Z'),
        back('M105 327 Q174 278 170 398 L135 360Z'),
    ],
    Supraespinoso: [b(47, 332, 143, 317, 24)],
    Infraespinoso: [b(55, 379, 146, 339, 48)],
    'Redondo menor': [b(92, 402, 139, 354, 13)],
    Subescapular: [inner('M46 331 L91 419 L143 346Z')],
    'Bíceps braquial': [a(159, 389, 179, 504, 24), a(140, 392, 173, 504, 24)],
    Braquial: [f(149, 436, 174, 524, 32)],
    Coracobraquial: [f(108, 336, 143, 452, 17)],
    'Tríceps braquial': [
        back('M127 371 Q104 453 156 530 L163 474 Q158 409 127 371Z'),
        back('M151 380 Q203 421 172 520 L160 452Z'),
        b(153, 427, 166, 533, 24),
    ],
    Ancóneo: [p(176, 505, 195, 554, 15)],
    Braquiorradial: [a(188, 485, 239, 676, 26)],
    'Pronador redondo': [a(154, 512, 214, 592, 17), f(166, 528, 211, 589, 12)],
    'Pronador cuadrado': [f(217, 652, 251, 643, 25)],
    Supinador: [f(184, 513, 201, 563, 22)],
    'Flexor radial del carpo': [a(163, 512, 247, 682, 18)],
    'Flexor cubital del carpo': [
        a(151, 511, 223, 691, 19),
        f(157, 544, 221, 687, 15),
    ],
    'Palmar largo': [a(161, 516, 235, 700, 9)],
    'Flexor superficial de los dedos': [
        f(157, 517, 231, 681, 27),
        f(203, 559, 234, 680, 16),
    ],
    'Flexor profundo de los dedos': [f(169, 538, 230, 710, 24)],
    'Flexor largo del pulgar': [f(199, 555, 256, 699, 14)],
    'Extensor radial largo del carpo': [p(187, 487, 250, 695, 19)],
    'Extensor radial corto del carpo': [p(187, 517, 240, 697, 17)],
    'Extensor cubital del carpo': [p(163, 526, 219, 687, 16)],
    'Extensor de los dedos': [p(179, 522, 234, 715, 24)],
    'Extensor del meñique': [p(173, 524, 221, 709, 9)],
    'Extensor del índice': [b(205, 604, 248, 719, 9)],
    'Abductor largo del pulgar': [b(196, 567, 258, 691, 14)],
    'Extensor corto del pulgar': [b(214, 610, 268, 712, 12)],
    'Extensor largo del pulgar': [b(192, 578, 262, 706, 9)],
    'Abductor corto del pulgar': [a(255, 699, 279, 734, 15)],
    'Flexor corto del pulgar': [
        a(247, 699, 272, 738, 14),
        f(242, 706, 270, 738, 12),
    ],
    'Oponente del pulgar': [f(250, 696, 285, 728, 17)],
    'Aductor del pulgar': [
        f(238, 705, 272, 739, 15),
        f(234, 743, 272, 741, 16),
    ],
    'Palmar corto': [a(219, 716, 240, 714, 13)],
    'Abductor del meñique': [a(220, 702, 217, 755, 12)],
    'Flexor corto del meñique': [a(225, 704, 221, 748, 11)],
    'Oponente del meñique': [f(227, 697, 216, 753, 13)],
    'Lumbricales de la mano': rays(260, 729, 12, 35, 4),
    'Interóseos dorsales de la mano': rays(263, 707, 13, 45, 4, true),
    'Interóseos palmares': rays(253, 709, 14, 40, 3),
    'Recto abdominal': [front('M6 435 L52 432 Q79 550 20 713 L6 713Z')],
    'Oblicuo externo': [front('M106 425 L66 468 L54 652 L96 608Z')],
    'Oblicuo interno': [f(94, 625, 53, 476, 48)],
    'Transverso del abdomen': [inner('M50 455 L100 472 L87 620 L43 645Z')],
    'Piramidal del abdomen': [f(18, 695, 3, 650, 13)],
    'Cuadrado lumbar': [b(33, 611, 67, 512, 29)],
    'Psoas menor': [f(23, 510, 35, 670, 9)],
    'Serrato anterior': [
        a(110, 378, 86, 429, 12),
        a(110, 411, 82, 461, 15),
        a(103, 441, 74, 505, 21),
    ],
    Diafragma: [
        f(4, 466, 28, 448, 15),
        inner('M23 446 Q92 442 110 510 Q72 488 20 470Z'),
        b(20, 467, 32, 530, 22),
    ],
    'Intercostales externos': [serial(47, 354, 47, 14, 10, 0)],
    'Intercostales internos': [serial(83, 355, -49, 14, 10, 0)],
    'Intercostales íntimos': [serial(65, 357, 31, 14, 10, 0)],
    Subcostales: [serial(48, 405, 19, 27, 3)],
    'Transverso del tórax': [f(8, 443, 58, 366, 23)],
    'Elevadores de las costillas': [
        serial(25, 325, 28, 14, 11),
        serial(25, 413, 35, 25, 3),
    ],
    'Elevador del ano': [
        f(8, 707, 10, 750, 13),
        f(19, 700, 18, 745, 16),
        f(45, 688, 25, 739, 21),
    ],
    Coccígeo: [b(48, 712, 9, 698, 22)],
    Esternocleidomastoideo: [a(42, 217, 6, 313, 11), a(41, 222, 26, 306, 12)],
    Platisma: [a(36, 216, 63, 318, 43)],
    'Escaleno anterior': [f(25, 245, 43, 308, 11)],
    'Escaleno medio': [f(29, 237, 52, 303, 14)],
    'Escaleno posterior': [f(34, 251, 65, 316, 10)],
    'Largo del cuello': [
        f(5, 236, 21, 270, 8),
        f(8, 253, 8, 311, 9),
        f(22, 278, 6, 313, 8),
    ],
    'Largo de la cabeza': [f(20, 273, 11, 221, 11)],
    'Recto anterior de la cabeza': [f(9, 218, 15, 239, 9)],
    'Recto lateral de la cabeza': [f(24, 216, 31, 237, 8)],
    'Esplenio de la cabeza': [b(6, 309, 41, 216, 23)],
    'Esplenio del cuello': [b(7, 341, 29, 246, 18)],
    'Recto posterior mayor de la cabeza': [b(5, 232, 28, 207, 12)],
    'Recto posterior menor de la cabeza': [b(3, 227, 11, 205, 9)],
    'Oblicuo superior de la cabeza': [b(28, 226, 39, 206, 10)],
    'Oblicuo inferior de la cabeza': [b(4, 237, 35, 225, 10)],
    Digástrico: [f(4, 246, 22, 262, 7), f(22, 262, 45, 219, 7)],
    Estilohioideo: [f(42, 213, 19, 254, 6)],
    Milohioideo: [f(34, 230, 5, 252, 16)],
    Genihioideo: [f(6, 241, 10, 266, 8)],
    Esternohioideo: [f(12, 310, 10, 259, 10)],
    Omohioideo: [f(14, 260, 34, 291, 7), f(34, 291, 88, 314, 7)],
    Esternotiroideo: [f(9, 313, 15, 280, 11)],
    Tirohioideo: [f(14, 278, 17, 258, 9)],
    Masetero: [a(49, 181, 35, 232, 19), f(42, 182, 30, 223, 14)],
    Temporal: [a(46, 131, 43, 196, 25)],
    'Pterigoideo medial': [f(28, 193, 40, 225, 10), f(21, 189, 38, 224, 11)],
    'Pterigoideo lateral': [f(17, 177, 48, 184, 8), f(22, 199, 48, 187, 10)],
    'Glúteo mayor': [back('M5 673 Q51 612 104 695 Q108 804 5 764Z')],
    'Glúteo medio': [p(20, 609, 104, 675, 49)],
    'Glúteo menor': [b(33, 622, 100, 675, 38)],
    'Tensor de la fascia lata': [a(100, 632, 119, 785, 19)],
    Piriforme: [b(12, 661, 102, 699, 20)],
    'Obturador interno': [b(37, 733, 104, 707, 21)],
    'Obturador externo': [f(22, 708, 99, 681, 20)],
    'Gemelo superior de la cadera': [b(40, 696, 100, 705, 11)],
    'Gemelo inferior de la cadera': [b(44, 724, 97, 713, 10)],
    'Cuadrado femoral': [b(42, 741, 99, 727, 20)],
    'Psoas mayor': [f(19, 529, 60, 729, 25)],
    Ilíaco: [inner('M30 615 Q69 575 104 631 L60 730Z')],
    Sartorio: [a(99, 651, 39, 964, 18)],
    'Aductor mayor': [f(18, 709, 77, 875, 43), b(30, 743, 63, 947, 27)],
    'Aductor largo': [a(15, 701, 67, 854, 37)],
    'Aductor corto': [f(22, 687, 70, 776, 29)],
    Grácil: [a(15, 725, 52, 984, 14)],
    Pectíneo: [f(26, 673, 73, 739, 25)],
    'Recto femoral': [
        front('M88 650 Q72 686 74 753 Q39 800 73 957 Q120 792 80 749Z'),
        f(67, 663, 74, 751, 14),
    ],
    'Vasto lateral (externo)': [a(113, 696, 91, 966, 42)],
    'Vasto medial (interno)': [a(69, 771, 43, 950, 37)],
    'Vasto intermedio': [f(87, 708, 74, 962, 41)],
    'Bíceps femoral': [p(56, 752, 109, 995, 34), b(91, 832, 111, 1001, 23)],
    Semitendinoso: [p(41, 754, 58, 992, 28)],
    Semimembranoso: [b(36, 765, 45, 991, 27)],
    Gastrocnemio: [p(57, 976, 71, 1170, 40), p(96, 980, 87, 1152, 36)],
    Sóleo: [b(83, 1011, 79, 1246, 64)],
    Plantar: [b(102, 975, 72, 1109, 10)],
    'Tibial anterior': [a(105, 999, 77, 1249, 26)],
    'Tibial posterior': [b(74, 1020, 63, 1236, 26)],
    'Peroneo largo': [a(113, 1011, 99, 1222, 17)],
    'Peroneo corto': [f(111, 1099, 98, 1248, 16)],
    'Peroneo tercero': [f(99, 1151, 105, 1284, 10)],
    'Extensor largo de los dedos del pie': [a(110, 1029, 92, 1266, 14)],
    'Extensor largo del dedo gordo': [f(95, 1108, 72, 1281, 14)],
    'Flexor largo de los dedos del pie': [b(60, 1052, 64, 1254, 16)],
    'Flexor largo del dedo gordo': [b(99, 1070, 71, 1261, 20)],
    Poplíteo: [b(105, 964, 60, 1011, 20)],
    'Articular de la rodilla': [f(72, 924, 72, 963, 18)],
    'Extensor corto de los dedos del pie': [a(93, 1284, 89, 1329, 20)],
    'Extensor corto del dedo gordo': [a(86, 1285, 71, 1331, 12)],
    'Abductor del dedo gordo': [f(75, 1280, 62, 1333, 12)],
    'Flexor corto del dedo gordo': [
        f(71, 1290, 64, 1336, 9),
        f(80, 1292, 71, 1335, 9),
    ],
    'Aductor del dedo gordo': [
        f(99, 1292, 70, 1325, 12),
        f(111, 1326, 66, 1330, 10),
    ],
    'Flexor corto de los dedos del pie': [f(82, 1280, 90, 1337, 21)],
    'Abductor del quinto dedo del pie': [f(89, 1282, 115, 1331, 11)],
    'Flexor corto del quinto dedo del pie': [f(99, 1306, 113, 1334, 10)],
    'Cuadrado plantar': [f(74, 1277, 83, 1310, 10), f(93, 1281, 86, 1311, 10)],
    'Lumbricales del pie': rays(103, 1308, 9, 24, 4).reverse(),
    'Interóseos dorsales del pie': rays(102, 1297, 9, 32, 4).reverse(),
    'Interóseos plantares': rays(105, 1303, 9, 29, 3).reverse(),
};
