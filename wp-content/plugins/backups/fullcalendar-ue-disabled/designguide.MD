# Design Guide - Glassmorphism for Government Websites

## Design Philosophy

Version 2.0 of FullCalendar Events introduces a modern glassmorphism design language specifically tailored for government, civic, and community websites. This design system balances contemporary aesthetics with the authority and trustworthiness required for public sector interfaces.

## What is Glassmorphism?

Glassmorphism is a UI design trend characterized by:
- **Frosted glass effect** - Semi-transparent backgrounds with backdrop blur
- **Layered depth** - Visual hierarchy through transparency and shadows
- **Light borders** - Subtle edges that define glass panels
- **Background blur** - Content behind glass elements remains visible but muted

### Why Glassmorphism for Government?

1. **Modern Yet Professional**: Conveys innovation while maintaining authority
2. **Visual Hierarchy**: Helps users focus on important information
3. **Accessibility**: When done correctly, improves readability with proper contrast
4. **Transparency Metaphor**: Literally represents government transparency visually

## Color Palette

### Primary Colors (Authority & Trust)

```css
--fce-primary: #1e40af;        /* Deep Blue - Main government color */
--fce-primary-light: #3b82f6;  /* Bright Blue - Interactive states */
--fce-primary-dark: #1e3a8a;   /* Navy - Headers and emphasis */
```

**Usage**: 
- Headers and titles
- Primary buttons and CTAs
- Active states
- Important information highlights

### Secondary Colors (Civic Engagement)

```css
--fce-secondary: #059669;      /* Green - Growth, sustainability, positive actions */
--fce-info: #0891b2;          /* Cyan - Informational content */
--fce-accent: #dc2626;         /* Red - Urgent items, important deadlines */
--fce-warning: #f59e0b;       /* Amber - Warnings and attention items */
```

**Usage**:
- Category differentiation
- Status indicators
- Action buttons (secondary)
- Visual interest and variety

### Neutral Grays

```css
--fce-gray-50: #f9fafb;   /* Lightest - Backgrounds */
--fce-gray-100: #f3f4f6;  /* Very light - Subtle sections */
--fce-gray-200: #e5e7eb;  /* Light - Borders, dividers */
--fce-gray-500: #6b7280;  /* Medium - Secondary text */
--fce-gray-700: #374151;  /* Dark - Body text */
--fce-gray-900: #111827;  /* Darkest - Headings */
```

## Glass Effect Settings

### Standard Glass Panel

```css
background: rgba(255, 255, 255, 0.85);
backdrop-filter: blur(12px);
border: 1px solid rgba(255, 255, 255, 0.3);
box-shadow: 0 8px 32px rgba(30, 64, 175, 0.12);
border-radius: 12px;
```

**Use for**: Main calendar container, modal windows, overlay panels

### Subtle Glass (Headers, Buttons)

```css
background: rgba(255, 255, 255, 0.85);
backdrop-filter: blur(8px);
border: 1.5px solid rgba(30, 64, 175, 0.2);
box-shadow: 0 2px 8px rgba(30, 64, 175, 0.08);
border-radius: 6px;
```

**Use for**: Buttons, navigation elements, cards

### Intense Glass (Tooltips, Popovers)

```css
background: rgba(17, 24, 39, 0.95);
backdrop-filter: blur(16px);
border: 1px solid rgba(255, 255, 255, 0.1);
box-shadow: 0 12px 40px rgba(0, 0, 0, 0.4);
border-radius: 12px;
```

**Use for**: Tooltips, dropdown menus, important notifications

## Typography

### Font Stack

```css
font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, 
             "Helvetica Neue", Arial, sans-serif;
```

**Why this stack?**
- System fonts load instantly (no FOUT/FOIT)
- Highly readable across all platforms
- Professional and neutral appearance
- Excellent accessibility
- Government/official aesthetic

### Type Scale

```css
--fce-font-size-base: 0.9375rem;  /* 15px - Body text */
--fce-font-size-sm: 0.875rem;     /* 14px - Supporting text */
--fce-font-size-lg: 1.125rem;     /* 18px - Subheadings */
--fce-font-size-xl: 1.5rem;       /* 24px - Page titles */
```

### Font Weights

- **400 (Regular)**: Body text, descriptions
- **500 (Medium)**: Event titles, labels
- **600 (Semi-bold)**: Buttons, column headers
- **700 (Bold)**: Page titles, emphasis

## Spacing System

Based on 4px base unit:

```css
--fce-spacing-xs: 0.25rem;  /* 4px */
--fce-spacing-sm: 0.5rem;   /* 8px */
--fce-spacing-md: 1rem;     /* 16px */
--fce-spacing-lg: 1.5rem;   /* 24px */
--fce-spacing-xl: 2rem;     /* 32px */
```

## Component Styles

### Buttons

**Primary Button (Glass Style)**
```css
.fc-button {
    background: rgba(255, 255, 255, 0.85);
    backdrop-filter: blur(8px);
    border: 1.5px solid rgba(30, 64, 175, 0.2);
    color: #1e40af;
    padding: 0.625rem 1.25rem;
    border-radius: 6px;
    font-weight: 600;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.fc-button:hover {
    background: rgba(30, 64, 175, 0.12);
    border-color: #1e40af;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(30, 64, 175, 0.16);
}
```

### Event Cards

**Glass Event Styling**
```css
.fc-event {
    backdrop-filter: blur(4px);
    border-left: 3px solid currentColor;
    border-radius: 6px;
    padding: 0.375rem 0.625rem;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.fc-event::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, 
        rgba(255, 255, 255, 0.3) 0%, 
        transparent 100%);
    border-radius: 6px;
    pointer-events: none;
}
```

### Tooltips

**Dark Glass Tooltip**
```css
.fc-event-tooltip {
    background: rgba(17, 24, 39, 0.95);
    backdrop-filter: blur(16px);
    color: white;
    padding: 1rem 1.5rem;
    border-radius: 12px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.4);
}
```

## Accessibility Guidelines

### Contrast Requirements

**WCAG 2.1 AA Standards:**
- Normal text (< 18pt): 4.5:1 minimum
- Large text (≥ 18pt): 3:1 minimum
- UI components: 3:1 minimum

**Our Implementation:**
- Primary blue (#1e40af) on white: 9.8:1 ✅
- Gray-700 (#374151) on white: 10.5:1 ✅
- All interactive elements exceed 3:1 ✅

### Glass Effect Accessibility

1. **Never rely on glass effect alone**: Always ensure sufficient contrast
2. **Increase blur for busy backgrounds**: More blur = better readability
3. **Use solid backgrounds for text**: Don't place text directly on blurred content
4. **Test with high contrast mode**: Ensure borders remain visible

### Focus States

All interactive elements must have visible focus indicators:

```css
*:focus-visible {
    outline: 3px solid rgba(59, 130, 246, 0.5);
    outline-offset: 2px;
}
```

## Responsive Behavior

### Mobile Optimizations (< 768px)

1. **Reduce blur intensity**: Less processing power needed
2. **Increase touch targets**: Minimum 44×44px
3. **Simplify glass layers**: Fewer transparent overlays
4. **Larger font sizes**: 16px minimum for body text

### Tablet (768px - 1024px)

- Maintain glass effects
- Adjust padding and spacing
- Stack toolbars vertically if needed

### Desktop (> 1024px)

- Full glass effects with maximum blur
- Expanded layouts
- Hover states and animations

## Dark Mode Adaptation

### Dark Glass Variables

```css
@media (prefers-color-scheme: dark) {
    :root {
        --fce-glass-bg: rgba(17, 24, 39, 0.85);
        --fce-glass-border: rgba(255, 255, 255, 0.1);
        --fce-glass-shadow: 0 8px 32px rgba(0, 0, 0, 0.4);
    }
}
```

### Dark Mode Principles

1. **Invert lightness, not hue**: Keep blues blue, just darker
2. **Increase contrast**: Dark backgrounds need lighter text
3. **Reduce saturation**: Bright colors are harsh in dark mode
4. **Test readability**: Ensure 4.5:1 contrast still achieved

## Browser Support

### Backdrop Filter Support

- ✅ Chrome 76+
- ✅ Safari 9+ (with -webkit prefix)
- ✅ Firefox 103+
- ✅ Edge 79+
- ⚠️ Degrades gracefully in older browsers

### Fallbacks

```css
/* Fallback for browsers without backdrop-filter */
@supports not (backdrop-filter: blur(12px)) {
    #fullcalendar {
        background: #ffffff;
        border: 2px solid #e5e7eb;
    }
}
```

## Performance Considerations

### Optimizing Glass Effects

1. **Limit blur radius**: 12-16px is optimal balance
2. **Reduce layering**: Max 3-4 glass layers
3. **Use GPU acceleration**: `will-change: backdrop-filter`
4. **Avoid animating blur**: Expensive operation

### Best Practices

- Use `backdrop-filter` sparingly
- Combine with `transform` for smooth animations
- Test on lower-end devices
- Provide reduced motion option

## Design Tokens

### Implementation

```css
:root {
    /* Colors */
    --color-primary: #1e40af;
    --color-secondary: #059669;
    
    /* Spacing */
    --space-unit: 0.25rem;
    --space-sm: calc(var(--space-unit) * 2);
    --space-md: calc(var(--space-unit) * 4);
    
    /* Effects */
    --blur-sm: 8px;
    --blur-md: 12px;
    --blur-lg: 16px;
    
    /* Transitions */
    --transition-fast: 150ms;
    --transition-base: 300ms;
    --transition-slow: 500ms;
}
```

## Examples from Government Sites

### Inspiration Sources

1. **Apple's macOS Big Sur**: Pioneered modern glassmorphism
2. **Microsoft Fluent Design**: Acrylic material system
3. **Gov.uk Design System**: Accessibility-first approach
4. **U.S. Web Design System**: Government standards
5. **Estonia e-Government**: Modern civic tech design

## Quick Start Templates

### Simple Glass Panel

```css
.glass-panel {
    background: var(--fce-glass-bg);
    backdrop-filter: blur(var(--fce-glass-blur));
    border: 1px solid var(--fce-glass-border);
    border-radius: var(--fce-radius-md);
    box-shadow: var(--fce-glass-shadow);
    padding: var(--fce-spacing-xl);
}
```

### Glass Button

```css
.glass-button {
    background: rgba(255, 255, 255, 0.85);
    backdrop-filter: blur(8px);
    border: 1.5px solid rgba(30, 64, 175, 0.2);
    border-radius: 6px;
    padding: 0.625rem 1.25rem;
    color: #1e40af;
    font-weight: 600;
    transition: all 0.3s ease;
}
```

### Glass Card

```css
.glass-card {
    background: rgba(255, 255, 255, 0.7);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.3);
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: 0 4px 16px rgba(30, 64, 175, 0.1);
}
```

## Resources

### Tools
- [Glass UI Generator](https://ui.glass/generator/)
- [Contrast Checker](https://webaim.org/resources/contrastchecker/)
- [Can I Use - Backdrop Filter](https://caniuse.com/css-backdrop-filter)

### Reading
- [WCAG 2.1 Guidelines](https://www.w3.org/WAI/WCAG21/quickref/)
- [U.S. Web Design System](https://designsystem.digital.gov/)
- [Glassmorphism in UI Design](https://www.interaction-design.org/literature/topics/glassmorphism)

---

**Version 2.0 - Built for democratic participation and civic engagement**