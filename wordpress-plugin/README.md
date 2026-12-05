# OLZ Prospectos (plugin de WordPress)

- `olz-prospectos/`: el plugin. Para instalarlo, descarga el zip del último build en Actions («OLZ-Prospectos») o comprime esta carpeta.
- `tests/`: pruebas automáticas. Córrelas con `./tests/run-tests.sh` (necesita PHP 8 con pdo_sqlite y Node 18+).

Cada push que toque `wordpress-plugin/` corre las pruebas en GitHub Actions y genera el zip del plugin.
