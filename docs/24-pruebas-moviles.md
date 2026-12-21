# JF-020 · Pruebas de uso móvil

## Alcance

- Chrome de escritorio con perfil táctil Pixel 5, 393 × 727 píxeles CSS. Se ejecuta en la integración continua.
- Emulador local Medium Phone, Android 17 API 37 y Chrome 145, 411 × 834 píxeles CSS. Ejecución independiente de GitHub Actions.
- Celular físico en la red wifi local, con una cuenta temporal y una rutina PPL. Resultado informado por el usuario.

## Recorrido reproducible

Tras instalar las dependencias, ejecutar `npm run build` y `npm run test:mobile`. El [recorrido](../tests/Browser/mobile.test.mjs) arranca Laravel en un puerto temporal de loopback con una cuenta ficticia y SQLite temporal. La suite general ejecuta también el recorrido de escritorio mediante `npm run test:browser`.

1. Iniciar sesión, añadir press de banca al catálogo y abrir un entrenamiento libre.
2. Pausar, continuar y añadir el ejercicio. Verificar que el contenido cabe sin desplazamiento horizontal.
3. Simular la desconexión en Chrome con la sesión abierta. Registrar 42,5 kg × 8, cerrar el teclado y confirmar. Verificar el estado local con una operación pendiente.
4. Cerrar la pestaña, restablecer la conexión y recuperar la operación desde Inicio. Recargar y comprobar el peso, las repeticiones y la confirmación.
5. Finalizar como parcial. Comprobar 340 kg en Historial e Inicio. Tocar el 1 de marzo en la vista anual abierta el 29 de febrero de 2028.

Para repetir en Android, usar un emulador desechable ya iniciado con Chrome configurado para pruebas y ADB disponible. Playwright reinicia Chrome. En PowerShell, sustituir el identificador por el de `adb devices` y definir `ADB_PATH` si adb no está en PATH.

```powershell
$env:JF_ANDROID_EMULATOR = 'emulator-5564'
try { npm run test:mobile } finally { Remove-Item Env:JF_ANDROID_EMULATOR }
```

## Validación en un celular físico

El usuario probó el registro de una serie en la rutina PPL de la cuenta temporal. Al salir del modo avión y recuperar la conexión, confirmó que la serie se guardó una sola vez. Con este resultado se cumple el criterio de sincronización sin duplicados para cerrar JF-020.

La validación física cubrió el registro y el retorno de la conexión. El modelo del celular y el navegador no se consignaron. Las pruebas automatizadas y del emulador se detallan arriba.
