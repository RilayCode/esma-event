@echo off
rem Traite les photos envoyees. Laisser cette fenetre ouverte pendant les envois.
cd /d "%~dp0.."
moteur\.venv\Scripts\python.exe moteur\travailler.py --boucle
pause
