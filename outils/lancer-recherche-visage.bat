@echo off
rem Recherche par visage : repond aux selfies envoyes depuis le site. Laisser cette fenetre ouverte.
cd /d "%~dp0.."
moteur\.venv\Scripts\python.exe moteur\rechercher.py
pause
