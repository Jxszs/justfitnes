# JF-020 · Pruebas de uso móvil

## Alcance

- Chrome de escritorio con perfil táctil Pixel 5, 393 × 727 píxeles CSS. Se ejecuta en la integración continua.
- Emulador local Medium Phone, Android 17 API 37 y Chrome 145, 411 × 834 píxeles CSS. Ejecución independiente de GitHub Actions.
- Pendiente de validar en un teléfono físico. No se comprobó Safari de iOS, la suspensión del proceso por el sistema ni la pérdida real de cobertura.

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

## Validación física pendiente

Con una cuenta de prueba, repetir el recorrido en el celular. Registrar modelo, sistema, navegador y resultado. Añadir una interrupción por bloqueo de pantalla, giro horizontal y vuelta a vertical, cambio entre wifi y datos y escritura con teclado decimal. Revisar que los botones sigan accesibles y que tras sincronizar haya una única serie y una única asistencia. La simulación de red de Chrome y el cierre de una pestaña cubren solo parte de estas condiciones.
