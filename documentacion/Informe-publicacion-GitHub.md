# Informe de publicación del proyecto en GitHub

**Sistema:** Sistema Web de Gestión de Residencias
**Institución:** Escuela Militar de Ingeniería, Unidad Académica Trópico
**Fecha:** 7 de diciembre de 2026
**Repositorio:** <https://github.com/jhamil-Nina/GESTION-DE-RESIDENCIA->
**Rama:** `main`

## Objetivo y acceso

Se sincronizó la versión actual del sistema con el repositorio remoto de GitHub. El repositorio ya estaba configurado como **público**, por lo que el docente y los integrantes del grupo pueden visualizar y clonar el proyecto desde el enlace, sin una invitación individual.

## Procedimiento y comandos utilizados

1. **Revisar la rama y los cambios locales:**

   ```bash
   git status --short --branch
   ```

2. **Preparar los cambios para el commit:**

   ```bash
   git add -A
   ```

3. **Comprobar que los cambios preparados no tengan errores de espacios:**

   ```bash
   git diff --cached --check
   ```

4. **Guardar una versión en el historial local:**

   ```bash
   git commit -m "Actualizar sistema de gestión de residencias"
   ```

5. **Enviar la versión a GitHub:**

   ```bash
   git push origin main
   ```

GitHub confirmó el envío del commit `30041c7` a `main`.

## Archivos y datos protegidos

El archivo `.env`, que contiene configuración y credenciales locales, está excluido por `.gitignore` y no se subió. Cada persona debe crear su propio `.env` usando `.env.example` como referencia. Las dependencias instaladas en `vendor` y `node_modules` también se excluyen; se pueden reconstruir con Composer y npm.

## Resultado

La rama `main` del repositorio público quedó actualizada con 83 archivos de código, migraciones, pruebas y documentación del sistema. Para compartir futuras modificaciones, se repite el ciclo de revisar (`git status`), preparar (`git add`), guardar (`git commit`) y sincronizar (`git push`).
