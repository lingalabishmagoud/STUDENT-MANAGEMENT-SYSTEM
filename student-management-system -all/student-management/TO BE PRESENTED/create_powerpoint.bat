@echo off
echo Creating PowerPoint Presentation for Student Management System...
echo.

REM Check if Python is installed
python --version >nul 2>&1
if errorlevel 1 (
    echo Error: Python is not installed or not in PATH.
    echo Please install Python from https://python.org
    pause
    exit /b 1
)

echo Python found. Checking for python-pptx library...

REM Try to import python-pptx
python -c "import pptx" >nul 2>&1
if errorlevel 1 (
    echo python-pptx library not found. Installing...
    pip install python-pptx
    if errorlevel 1 (
        echo Error: Failed to install python-pptx library.
        echo Please run: pip install python-pptx
        pause
        exit /b 1
    )
)

echo Creating PowerPoint presentation...
python generate_powerpoint.py

if errorlevel 1 (
    echo Error: Failed to create PowerPoint presentation.
    pause
    exit /b 1
)

echo.
echo PowerPoint presentation created successfully!
echo File: Student_Management_System.pptx
echo.
echo You can now open the .pptx file in Microsoft PowerPoint or any compatible application.
echo.
pause
