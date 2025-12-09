document.addEventListener('DOMContentLoaded', function() {
    const templateSelect = document.getElementById('templateSelect');
    const templateInput = document.getElementById('templateInput');
    const previewImage = document.getElementById('previewImage');
    const templatePreview = document.getElementById('templatePreview');
    const nameInput = document.getElementById('nameInput');
    const fontSize = document.getElementById('fontSize');
    const fontColor = document.getElementById('fontColor');
    const alignmentSelect = document.getElementById('alignmentSelect');
    const fontSelect = document.getElementById('fontSelect');
    const posX = document.getElementById('posX');
    const posY = document.getElementById('posY');
    const enablePositioningBtn = document.getElementById('enablePositioning');
    const previewCanvas = document.getElementById('previewCanvas');
    const namePreview = document.getElementById('namePreview');
    const livePreview = document.getElementById('livePreview');
    
    let isPositioningMode = false;
    let currentTemplate = templateSelect.value;

    // Template selection change
    templateSelect.addEventListener('change', function() {
        currentTemplate = this.value;
        templateInput.value = currentTemplate;
        previewImage.src = currentTemplate;
        updatePreview();
    });

    // Update preview when inputs change
    nameInput.addEventListener('input', updatePreview);
    fontSize.addEventListener('input', updatePreview);
    fontColor.addEventListener('input', updatePreview);
    alignmentSelect.addEventListener('change', updatePreview);
    fontSelect.addEventListener('change', updatePreview);
    posX.addEventListener('input', updatePreview);
    posY.addEventListener('input', updatePreview);

    // Enable/Disable positioning mode
    enablePositioningBtn.addEventListener('click', function() {
        isPositioningMode = !isPositioningMode;
        templatePreview.classList.toggle('positioning-active', isPositioningMode);
        
        if (isPositioningMode) {
            this.innerHTML = '<i class="fas fa-times"></i> Disable Positioning';
            this.classList.remove('btn-outline-secondary');
            this.classList.add('btn-danger');
            previewImage.style.cursor = 'crosshair';
        } else {
            this.innerHTML = '<i class="fas fa-crosshairs"></i> Enable Positioning';
            this.classList.remove('btn-danger');
            this.classList.add('btn-outline-secondary');
            previewImage.style.cursor = 'default';
            removePositionIndicator();
        }
    });

    // Handle click on template preview for positioning
    previewImage.addEventListener('click', function(e) {
        if (!isPositioningMode) return;
        
        const rect = this.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;
        
        // Calculate actual image coordinates
        const img = this;
        const naturalWidth = img.naturalWidth || img.width;
        const naturalHeight = img.naturalHeight || img.height;
        const displayWidth = img.width || rect.width;
        const displayHeight = img.height || rect.height;
        
        const scaleX = naturalWidth / displayWidth;
        const scaleY = naturalHeight / displayHeight;
        
        const actualX = Math.round(x * scaleX);
        const actualY = Math.round(y * scaleY);
        
        posX.value = actualX;
        posY.value = actualY;
        
        // Show position indicator
        showPositionIndicator(x, y);
        
        updatePreview();
    });

    // Load template image for canvas preview
    function loadTemplateForPreview(callback) {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = function() {
            const maxWidth = 400;
            const maxHeight = 400;
            let width = img.width;
            let height = img.height;
            
            if (width > maxWidth || height > maxHeight) {
                const ratio = Math.min(maxWidth / width, maxHeight / height);
                width = width * ratio;
                height = height * ratio;
            }
            
            previewCanvas.width = width;
            previewCanvas.height = height;
            
            const ctx = previewCanvas.getContext('2d');
            ctx.clearRect(0, 0, width, height);
            ctx.drawImage(img, 0, 0, width, height);
            
            if (callback) callback(width, height);
        };
        img.onerror = function() {
            console.error('Failed to load template image');
        };
        img.src = currentTemplate;
    }

    // Update live preview
    function updatePreview() {
        const name = nameInput.value || 'Your Name Here';
        const size = parseInt(fontSize.value) || 60;
        const color = fontColor.value;
        const alignment = alignmentSelect.value;
        
        loadTemplateForPreview(function(canvasWidth, canvasHeight) {
            const ctx = previewCanvas.getContext('2d');
            const imgNaturalWidth = previewImage.naturalWidth || previewImage.width || canvasWidth;
            const scale = canvasWidth / imgNaturalWidth;
            
            // Calculate font size for preview
            const previewSize = size * scale;
            
            ctx.font = `${previewSize}px Arial`;
            ctx.fillStyle = color;
            ctx.textAlign = alignment === 'center' ? 'center' : (alignment === 'right' ? 'right' : 'left');
            ctx.textBaseline = 'middle';
            
            // Calculate position
            let x, y;
            if (posX.value && posY.value) {
                x = parseFloat(posX.value) * scale;
                y = parseFloat(posY.value) * scale;
                
                if (alignment === 'center') {
                    // x is already at center point
                } else if (alignment === 'right') {
                    const metrics = ctx.measureText(name);
                    // Adjust for right alignment
                } else {
                    // Left alignment, x is already left point
                }
            } else {
                x = canvasWidth / 2;
                y = canvasHeight * 0.75;
            }
            
            // Draw text
            ctx.fillText(name, x, y);
            
            // Update overlay preview
            updateOverlayPreview(name, size, color, canvasWidth, canvasHeight, scale);
        });
    }

    // Update overlay preview
    function updateOverlayPreview(name, size, color, canvasWidth, canvasHeight, scale) {
        namePreview.textContent = name;
        namePreview.style.fontSize = (size * scale * 0.8) + 'px';
        namePreview.style.color = color;
        
        let left, top;
        if (posX.value && posY.value) {
            left = (parseFloat(posX.value) * scale / canvasWidth) * 100;
            top = (parseFloat(posY.value) * scale / canvasHeight) * 100;
        } else {
            left = 50;
            top = 75;
        }
        
        namePreview.style.left = left + '%';
        namePreview.style.top = top + '%';
        
        // Apply text alignment
        if (alignmentSelect.value === 'center') {
            namePreview.style.transform = 'translate(-50%, -50%)';
            namePreview.style.textAlign = 'center';
        } else if (alignmentSelect.value === 'right') {
            namePreview.style.transform = 'translate(0, -50%)';
            namePreview.style.textAlign = 'right';
        } else {
            namePreview.style.transform = 'translate(0, -50%)';
            namePreview.style.textAlign = 'left';
        }
    }

    // Show position indicator
    function showPositionIndicator(x, y) {
        removePositionIndicator();
        
        const indicator = document.createElement('div');
        indicator.className = 'position-indicator';
        indicator.style.left = x + 'px';
        indicator.style.top = y + 'px';
        
        templatePreview.style.position = 'relative';
        templatePreview.appendChild(indicator);
        
        setTimeout(function() {
            indicator.style.opacity = '0';
            indicator.style.transition = 'opacity 0.5s';
            setTimeout(function() {
                removePositionIndicator();
            }, 500);
        }, 2000);
    }

    // Remove position indicator
    function removePositionIndicator() {
        const indicator = templatePreview.querySelector('.position-indicator');
        if (indicator) {
            indicator.remove();
        }
    }

    // Initial preview update
    previewImage.addEventListener('load', function() {
        setTimeout(updatePreview, 100);
    });
    
    // Update preview when image loads
    if (previewImage.complete && previewImage.naturalWidth > 0) {
        setTimeout(updatePreview, 100);
    } else {
        // Wait for image to load
        const checkImageLoaded = setInterval(function() {
            if (previewImage.complete && (previewImage.naturalWidth > 0 || previewImage.width > 0)) {
                clearInterval(checkImageLoaded);
                updatePreview();
            }
        }, 100);
        
        // Timeout after 5 seconds
        setTimeout(function() {
            clearInterval(checkImageLoaded);
            if (previewImage.width > 0) {
                updatePreview();
            }
        }, 5000);
    }

    // Handle file upload preview
    const templateUpload = document.getElementById('templateUpload');
    if (templateUpload) {
        templateUpload.addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    previewImage.src = event.target.result;
                    currentTemplate = event.target.result;
                    updatePreview();
                };
                reader.readAsDataURL(file);
            }
        });
    }
});

