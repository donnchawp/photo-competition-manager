# Progress Meter Types Implementation Plan

> **For Claude:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Add four selectable progress meter styles (bar, line, dots, radial) to the slideshow, configurable from the settings page with live previews.

**Architecture:** A new `progress_meter_type` setting stored in the competition settings `slideshow` array. Both slideshow JS files use a renderer pattern — a small object per meter type with `create()`, `update(progress)`, and `reset()` methods. The settings page renders four clickable preview cards with live CSS animations.

**Tech Stack:** PHP (WordPress settings), vanilla JS (jQuery), CSS animations

---

### Task 1: Add `progress_meter_type` to Competition_Settings defaults

**Files:**
- Modify: `src/includes/Support/class-competition-settings.php:93-95`

**Step 1: Add the field to defaults**

In the `defaults()` method, change the `slideshow` array from:

```php
'slideshow'       => array(
    'duration_seconds' => 10,
),
```

to:

```php
'slideshow'       => array(
    'duration_seconds'    => 10,
    'progress_meter_type' => 'bar',
),
```

**Step 2: Add validation for the new field**

In the `validate()` method, after the `voting.ui_type` validation block (around line 269), add:

```php
if ( isset( $settings['slideshow']['progress_meter_type'] ) ) {
    $valid_meter_types = array( 'bar', 'line', 'dots', 'radial' );
    if ( ! in_array( $settings['slideshow']['progress_meter_type'], $valid_meter_types, true ) ) {
        return new WP_Error( 'invalid_meter_type', __( 'Progress meter type must be "bar", "line", "dots", or "radial".', 'photo-competition-manager' ) );
    }
}
```

**Step 3: Commit**

```bash
git add src/includes/Support/class-competition-settings.php
git commit -m "feat: add progress_meter_type to competition settings defaults and validation"
```

---

### Task 2: Add meter type selector to the settings page

**Files:**
- Modify: `src/admin/class-settings-controller.php`

**Step 1: Read the meter type in `render()`**

After line 313 (`$voting = Competition_Settings::get_voting_config( $settings );`), add:

```php
$slideshow          = $settings['slideshow'] ?? array();
$progress_meter_type = $slideshow['progress_meter_type'] ?? 'bar';
```

**Step 2: Add the Slideshow section UI in `render()`**

After the Score Matrix field (after line 413, before the Email Configuration `<h2>`), add:

```php
echo '<h2>' . esc_html__( 'Slideshow', 'photo-competition-manager' ) . '</h2>';

echo '<p>';
echo '<label>' . esc_html__( 'Progress Meter Style', 'photo-competition-manager' ) . '</label>';
echo '</p>';

$meter_types = array(
    'bar'    => __( 'Bar', 'photo-competition-manager' ),
    'line'   => __( 'Thin Line', 'photo-competition-manager' ),
    'dots'   => __( 'Dots', 'photo-competition-manager' ),
    'radial' => __( 'Radial', 'photo-competition-manager' ),
);

echo '<div class="progress-meter-selector" style="display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 20px;">';

foreach ( $meter_types as $type => $label ) {
    $is_active = ( $type === $progress_meter_type ) ? ' active' : '';
    echo '<label class="progress-meter-card' . esc_attr( $is_active ) . '" style="cursor: pointer; border: 2px solid ' . ( $is_active ? '#0073aa' : '#ddd' ) . '; border-radius: 8px; padding: 12px; text-align: center; background: #1a1a1a; min-width: 140px; transition: border-color 0.2s;">';
    echo '<input type="radio" name="progress_meter_type" value="' . esc_attr( $type ) . '"' . checked( $progress_meter_type, $type, false ) . ' style="display: none;" />';
    echo '<div class="meter-preview" data-meter-type="' . esc_attr( $type ) . '" style="height: 50px; position: relative; margin-bottom: 8px; overflow: hidden; border-radius: 4px;"></div>';
    echo '<span style="color: #666; font-size: 13px; font-weight: 600;">' . esc_html( $label ) . '</span>';
    echo '</label>';
}

echo '</div>';
echo '<span class="description">' . esc_html__( 'Choose the progress indicator style shown during the slideshow.', 'photo-competition-manager' ) . '</span>';
```

**Step 3: Save the setting in `handle_actions()`**

After line 209 (`$click_image_to_zoom = ...`), add:

```php
$progress_meter_type_input = sanitize_text_field( $this->get_post_string( 'progress_meter_type', 'bar' ) );
if ( ! in_array( $progress_meter_type_input, array( 'bar', 'line', 'dots', 'radial' ), true ) ) {
    $progress_meter_type_input = 'bar';
}
```

Then update the `$settings` array's `slideshow` entry (around line 237) from:

```php
'slideshow'       => array(
    'duration_seconds' => 10,
),
```

to:

```php
'slideshow'       => array(
    'duration_seconds'    => 10,
    'progress_meter_type' => $progress_meter_type_input,
),
```

**Step 4: Add preview animation JS to `enqueue_assets()`**

Add the following JavaScript to the existing inline script block in `enqueue_assets()` (inside the DOMContentLoaded handler, after the grade management code around line 127):

```javascript
// Progress meter preview animations
document.querySelectorAll('.progress-meter-card').forEach(function(card) {
    card.addEventListener('click', function() {
        document.querySelectorAll('.progress-meter-card').forEach(function(c) {
            c.classList.remove('active');
            c.style.borderColor = '#ddd';
        });
        card.classList.add('active');
        card.style.borderColor = '#0073aa';
    });
});

// Animate previews
function animatePreviews() {
    var duration = 3000;
    var startTime = Date.now();

    function tick() {
        var elapsed = Date.now() - startTime;
        var progress = (elapsed % duration) / duration;

        document.querySelectorAll('.meter-preview').forEach(function(preview) {
            var type = preview.dataset.meterType;
            renderMeterPreview(preview, type, progress);
        });

        requestAnimationFrame(tick);
    }

    tick();
}

function renderMeterPreview(container, type, progress) {
    if (!container._initialized) {
        container._initialized = true;
        container.innerHTML = '';

        if (type === 'bar') {
            container.style.display = 'flex';
            container.style.alignItems = 'flex-end';
            var track = document.createElement('div');
            track.style.cssText = 'width:100%;height:8px;background:rgba(255,255,255,0.2);border-radius:0;';
            var fill = document.createElement('div');
            fill.style.cssText = 'height:100%;background:#0073aa;transition:width 100ms linear;border-radius:0;';
            fill.className = 'meter-fill';
            track.appendChild(fill);
            container.appendChild(track);
        } else if (type === 'line') {
            container.style.display = 'flex';
            container.style.alignItems = 'flex-end';
            var track = document.createElement('div');
            track.style.cssText = 'width:100%;height:3px;background:rgba(255,255,255,0.1);';
            var fill = document.createElement('div');
            fill.style.cssText = 'height:100%;background:#fff;box-shadow:0 0 8px rgba(255,255,255,0.6);transition:width 100ms linear;';
            fill.className = 'meter-fill';
            track.appendChild(fill);
            container.appendChild(track);
        } else if (type === 'dots') {
            container.style.display = 'flex';
            container.style.alignItems = 'flex-end';
            container.style.justifyContent = 'center';
            container.style.gap = '4px';
            container.style.paddingBottom = '4px';
            for (var i = 0; i < 15; i++) {
                var dot = document.createElement('div');
                dot.style.cssText = 'width:6px;height:6px;border-radius:50%;background:rgba(255,255,255,0.2);transition:background 0.2s,transform 0.2s;';
                dot.className = 'meter-dot';
                container.appendChild(dot);
            }
        } else if (type === 'radial') {
            container.style.display = 'flex';
            container.style.alignItems = 'center';
            container.style.justifyContent = 'center';
            var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('width', '40');
            svg.setAttribute('height', '40');
            svg.setAttribute('viewBox', '0 0 40 40');
            var bgCircle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            bgCircle.setAttribute('cx', '20');
            bgCircle.setAttribute('cy', '20');
            bgCircle.setAttribute('r', '16');
            bgCircle.setAttribute('fill', 'none');
            bgCircle.setAttribute('stroke', 'rgba(255,255,255,0.2)');
            bgCircle.setAttribute('stroke-width', '3');
            svg.appendChild(bgCircle);
            var circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            circle.setAttribute('cx', '20');
            circle.setAttribute('cy', '20');
            circle.setAttribute('r', '16');
            circle.setAttribute('fill', 'none');
            circle.setAttribute('stroke', '#0073aa');
            circle.setAttribute('stroke-width', '3');
            circle.setAttribute('stroke-linecap', 'round');
            circle.setAttribute('transform', 'rotate(-90 20 20)');
            var circumference = 2 * Math.PI * 16;
            circle.setAttribute('stroke-dasharray', circumference);
            circle.setAttribute('stroke-dashoffset', circumference);
            circle.className.baseVal = 'meter-ring';
            svg.appendChild(circle);
            container.appendChild(svg);
        }
    }

    // Update animation state
    if (type === 'bar' || type === 'line') {
        var fill = container.querySelector('.meter-fill');
        if (fill) fill.style.width = (progress * 100) + '%';
    } else if (type === 'dots') {
        var dots = container.querySelectorAll('.meter-dot');
        var filledCount = Math.floor(progress * dots.length);
        dots.forEach(function(dot, i) {
            if (i < filledCount) {
                dot.style.background = '#0073aa';
                dot.style.transform = 'scale(1.3)';
            } else if (i === filledCount) {
                dot.style.background = 'rgba(0,115,170,0.5)';
                dot.style.transform = 'scale(1.1)';
            } else {
                dot.style.background = 'rgba(255,255,255,0.2)';
                dot.style.transform = 'scale(1)';
            }
        });
    } else if (type === 'radial') {
        var ring = container.querySelector('.meter-ring');
        if (ring) {
            var circumference = 2 * Math.PI * 16;
            ring.setAttribute('stroke-dashoffset', circumference * (1 - progress));
        }
    }
}

animatePreviews();
```

**Step 5: Commit**

```bash
git add src/admin/class-settings-controller.php
git commit -m "feat: add progress meter type selector with live previews to settings page"
```

---

### Task 3: Add CSS for all four meter types in the slideshow

**Files:**
- Modify: `src/assets/css/slideshow.css:149-162`

**Step 1: Replace existing progress bar CSS with multi-type styles**

Replace the existing `.slideshow-progress` block (lines 149-162) with:

```css
/* Progress Meter - shared container */
.slideshow-progress {
	position: absolute;
	bottom: 0;
	left: 0;
	width: 100%;
	height: 8px;
	background: rgba(255, 255, 255, 0.2);
}

.slideshow-progress .progress-bar {
	height: 100%;
	background: #0073aa;
	transition: width 100ms linear;
}

/* Progress Meter - Thin Line */
.slideshow-progress.meter-line {
	height: 3px;
	background: rgba(255, 255, 255, 0.1);
}

.slideshow-progress.meter-line .progress-bar {
	background: #fff;
	box-shadow: 0 0 8px rgba(255, 255, 255, 0.6);
}

/* Progress Meter - Dots */
.slideshow-progress.meter-dots {
	height: 20px;
	background: transparent;
	display: flex;
	align-items: center;
	justify-content: center;
	gap: 6px;
}

.slideshow-progress.meter-dots .progress-bar {
	display: none;
}

.slideshow-progress.meter-dots .meter-dot {
	width: 8px;
	height: 8px;
	border-radius: 50%;
	background: rgba(255, 255, 255, 0.2);
	transition: background 0.2s ease, transform 0.2s ease;
	flex-shrink: 0;
}

.slideshow-progress.meter-dots .meter-dot.filled {
	background: #0073aa;
	transform: scale(1.4);
}

.slideshow-progress.meter-dots .meter-dot.filling {
	background: rgba(0, 115, 170, 0.5);
	transform: scale(1.2);
}

/* Progress Meter - Radial */
.slideshow-progress.meter-radial {
	width: auto;
	height: auto;
	background: transparent;
	position: absolute;
	bottom: 16px;
	right: 16px;
	left: auto;
}

.slideshow-progress.meter-radial .progress-bar {
	display: none;
}

.slideshow-progress.meter-radial svg {
	width: 44px;
	height: 44px;
	filter: drop-shadow(0 0 4px rgba(0, 0, 0, 0.5));
}

.slideshow-progress.meter-radial .meter-ring {
	transition: stroke-dashoffset 100ms linear;
}
```

**Step 2: Commit**

```bash
git add src/assets/css/slideshow.css
git commit -m "feat: add CSS for all four progress meter types (bar, line, dots, radial)"
```

---

### Task 4: Implement meter renderer pattern in the frontend slideshow JS

**Files:**
- Modify: `src/assets/js/slideshow.js`

**Step 1: Add meter renderers object**

After the constructor method (after line 41), add:

```javascript
/**
 * Create meter renderer based on type.
 */
createMeterRenderer(type) {
    const self = this;
    const $progress = this.$container.find('.slideshow-progress');
    const $progressBar = this.$progressBar;

    if (type === 'line') {
        $progress.addClass('meter-line');
        return {
            update(progress) { $progressBar.css('width', progress + '%'); },
            reset() { $progressBar.css('width', '0%'); },
            destroy() { $progress.removeClass('meter-line'); }
        };
    }

    if (type === 'dots') {
        $progress.addClass('meter-dots');
        // Create 20 dots
        for (let i = 0; i < 20; i++) {
            $progress.append('<div class="meter-dot"></div>');
        }
        const $dots = $progress.find('.meter-dot');
        return {
            update(progress) {
                const filledCount = Math.floor(progress / 100 * $dots.length);
                $dots.each(function(i) {
                    const $dot = $(this);
                    $dot.removeClass('filled filling');
                    if (i < filledCount) {
                        $dot.addClass('filled');
                    } else if (i === filledCount) {
                        $dot.addClass('filling');
                    }
                });
            },
            reset() {
                $dots.removeClass('filled filling');
            },
            destroy() {
                $dots.remove();
                $progress.removeClass('meter-dots');
            }
        };
    }

    if (type === 'radial') {
        $progress.addClass('meter-radial');
        const circumference = 2 * Math.PI * 16;
        const svg = '<svg width="44" height="44" viewBox="0 0 44 44">' +
            '<circle cx="22" cy="22" r="16" fill="none" stroke="rgba(255,255,255,0.2)" stroke-width="3"/>' +
            '<circle class="meter-ring" cx="22" cy="22" r="16" fill="none" stroke="#0073aa" stroke-width="3" stroke-linecap="round" transform="rotate(-90 22 22)" stroke-dasharray="' + circumference + '" stroke-dashoffset="' + circumference + '"/>' +
            '</svg>';
        $progress.append(svg);
        const $ring = $progress.find('.meter-ring');
        return {
            update(progress) {
                $ring.attr('stroke-dashoffset', circumference * (1 - progress / 100));
            },
            reset() {
                $ring.attr('stroke-dashoffset', circumference);
            },
            destroy() {
                $progress.find('svg').remove();
                $progress.removeClass('meter-radial');
            }
        };
    }

    // Default: 'bar' — uses existing HTML, no changes needed
    return {
        update(progress) { $progressBar.css('width', progress + '%'); },
        reset() { $progressBar.css('width', '0%'); },
        destroy() {}
    };
}
```

**Step 2: Initialize the meter renderer in `start()`**

Near the top of the constructor (around line 27, after `this.ajaxUrl`), add:

```javascript
this.meterType = this.$container.data('meter-type') || 'bar';
```

In the `start()` method, before `this.showImage(0)` (around line 107), add:

```javascript
// Initialize meter renderer
this.meterRenderer = this.createMeterRenderer(this.meterType);
```

**Step 3: Use the renderer in `startAutoAdvance()` and related methods**

In `startAutoAdvance()` (lines 309-316), replace:

```javascript
this.$progressBar.css('width', '0%');
```

with:

```javascript
if (this.meterRenderer) this.meterRenderer.reset();
```

And replace:

```javascript
this.$progressBar.css('width', progress + '%');
```

with:

```javascript
if (this.meterRenderer) this.meterRenderer.update(progress);
```

In `updateImageInfo()` (line 225), replace:

```javascript
this.$progressBar.css('width', '0%');
```

with:

```javascript
if (this.meterRenderer) this.meterRenderer.reset();
```

In `stop()` (line 167), replace:

```javascript
this.$progressBar.css('width', '0%');
```

with:

```javascript
if (this.meterRenderer) {
    this.meterRenderer.reset();
    this.meterRenderer.destroy();
}
```

In `endSlideshow()` (line 260), replace:

```javascript
this.$progressBar.css('width', '0%');
```

with:

```javascript
if (this.meterRenderer) {
    this.meterRenderer.reset();
    this.meterRenderer.destroy();
}
```

**Step 4: Commit**

```bash
git add src/assets/js/slideshow.js
git commit -m "feat: implement meter renderer pattern in frontend slideshow JS"
```

---

### Task 5: Implement meter renderer pattern in admin slideshow JS

**Files:**
- Modify: `src/assets/js/admin-slideshow.js`

**Step 1: Add the same `createMeterRenderer()` method**

After the constructor (line 38), add the same `createMeterRenderer()` method as in Task 4, but adapted for the admin selectors:

```javascript
createMeterRenderer(type) {
    const $progress = this.$display.find('.slideshow-progress');
    const $progressBar = this.$progressBar;

    if (type === 'line') {
        $progress.addClass('meter-line');
        return {
            update(progress) { $progressBar.css('width', progress + '%'); },
            reset() { $progressBar.css('width', '0%'); },
            destroy() { $progress.removeClass('meter-line'); }
        };
    }

    if (type === 'dots') {
        $progress.addClass('meter-dots');
        for (let i = 0; i < 20; i++) {
            $progress.append('<div class="meter-dot"></div>');
        }
        const $dots = $progress.find('.meter-dot');
        return {
            update(progress) {
                const filledCount = Math.floor(progress / 100 * $dots.length);
                $dots.each(function(i) {
                    const $dot = $(this);
                    $dot.removeClass('filled filling');
                    if (i < filledCount) {
                        $dot.addClass('filled');
                    } else if (i === filledCount) {
                        $dot.addClass('filling');
                    }
                });
            },
            reset() { $dots.removeClass('filled filling'); },
            destroy() { $dots.remove(); $progress.removeClass('meter-dots'); }
        };
    }

    if (type === 'radial') {
        $progress.addClass('meter-radial');
        const circumference = 2 * Math.PI * 16;
        const svg = '<svg width="44" height="44" viewBox="0 0 44 44">' +
            '<circle cx="22" cy="22" r="16" fill="none" stroke="rgba(255,255,255,0.2)" stroke-width="3"/>' +
            '<circle class="meter-ring" cx="22" cy="22" r="16" fill="none" stroke="#0073aa" stroke-width="3" stroke-linecap="round" transform="rotate(-90 22 22)" stroke-dasharray="' + circumference + '" stroke-dashoffset="' + circumference + '"/>' +
            '</svg>';
        $progress.append(svg);
        const $ring = $progress.find('.meter-ring');
        return {
            update(progress) { $ring.attr('stroke-dashoffset', circumference * (1 - progress / 100)); },
            reset() { $ring.attr('stroke-dashoffset', circumference); },
            destroy() { $progress.find('svg').remove(); $progress.removeClass('meter-radial'); }
        };
    }

    // Default: bar
    return {
        update(progress) { $progressBar.css('width', progress + '%'); },
        reset() { $progressBar.css('width', '0%'); },
        destroy() {}
    };
}
```

**Step 2: Read the meter type setting**

In the constructor, after `this.imageCache = new Map();` (line 35), add:

```javascript
this.meterType = $('#slideshow-meter-type').val() || 'bar';
```

**Step 3: Initialize renderer in `start()`**

In `start()`, before `this.showImage(0, true)` (line 274), add:

```javascript
this.meterRenderer = this.createMeterRenderer(this.meterType);
```

**Step 4: Use the renderer in `startAutoAdvance()`**

In `startAutoAdvance()`, replace:

```javascript
this.$progressBar.css('width', '0%');
```

(line 421) with:

```javascript
if (this.meterRenderer) this.meterRenderer.reset();
```

Replace:

```javascript
self.$progressBar.css('width', progress + '%');
```

(line 435) with:

```javascript
if (self.meterRenderer) self.meterRenderer.update(progress);
```

**Step 5: Use the renderer in `showImage()`**

In `showImage()`, replace both instances of:

```javascript
this.$progressBar.css('width', '0%');
```

(lines 361 and 378) with:

```javascript
if (this.meterRenderer) this.meterRenderer.reset();
```

**Step 6: Use the renderer in `stop()`**

In `stop()`, replace:

```javascript
this.$progressBar.css('width', '0%');
```

(line 335) with:

```javascript
if (this.meterRenderer) {
    this.meterRenderer.reset();
    this.meterRenderer.destroy();
}
```

**Step 7: Commit**

```bash
git add src/assets/js/admin-slideshow.js
git commit -m "feat: implement meter renderer pattern in admin slideshow JS"
```

---

### Task 6: Pass meter type setting to both slideshow contexts

**Files:**
- Modify: `src/public/class-slideshow-shortcode.php:169-174`
- Modify: `src/admin/class-voting-controller.php:660`
- Modify: `src/admin/class-admin-screen.php:282-290`

**Step 1: Pass meter type as data attribute in the frontend shortcode**

In `render_slideshow_interface()`, on the `<div class="photo-comp-slideshow-container"` element (line 169), add a new data attribute. After line 174 (`data-images="..."`), add:

```php
data-meter-type="<?php echo esc_attr( $settings['slideshow']['progress_meter_type'] ?? 'bar' ); ?>"
```

This requires passing `$settings` into the method. Update the method signature from:

```php
private function render_slideshow_interface( object $competition, string $category, string $category_label, array $image_data ): void {
```

to:

```php
private function render_slideshow_interface( object $competition, string $category, string $category_label, array $image_data, array $settings ): void {
```

And update the call in `render()` (line 151) from:

```php
$this->render_slideshow_interface( $competition, $category, $category_label, $image_data );
```

to:

```php
$this->render_slideshow_interface( $competition, $category, $category_label, $image_data, $settings );
```

**Step 2: Pass meter type as hidden input in the admin voting controller**

In `class-voting-controller.php`, after line 660 (`<input type="hidden" id="slideshow-duration-setting" value="20" />`), add:

```php
$meter_type = $active_settings['slideshow']['progress_meter_type'] ?? 'bar';
echo '<input type="hidden" id="slideshow-meter-type" value="' . esc_attr( $meter_type ) . '" />';
```

Note: `$active_settings` should already be available in the render context. If it's not, read it from the global settings variable that's already being computed in the render method. Check the surrounding code to use the correct variable name.

**Step 3: Commit**

```bash
git add src/public/class-slideshow-shortcode.php src/admin/class-voting-controller.php
git commit -m "feat: pass progress meter type setting to both slideshow contexts"
```

---

### Task 7: Manual testing checklist

Test the following scenarios:

1. **Settings page**: Visit Settings page. Verify the four meter preview cards appear with live animations. Click each card and verify the selection highlights. Save settings and verify the selection persists after page reload.

2. **Admin slideshow (Voting Controls)**: Start a slideshow from the voting controls page. Verify the selected meter type is displayed. Check all four types by changing the setting and reloading.

3. **Frontend slideshow**: Use the `[competition_slideshow]` shortcode. Verify it reads the meter type from competition settings.

4. **Manual mode**: Enter critique/manual mode. Verify the meter is hidden regardless of type.

5. **Default behavior**: For competitions created before this change, verify the default `bar` type is used (backward compatibility via `array_replace_recursive` in `parse()`).
