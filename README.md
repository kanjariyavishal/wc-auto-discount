# WooCommerce Dynamic Auto Discount System

## Overview
This project implements a dynamic discount system in WooCommerce using hooks and OOP PHP.

## Features
- Admin-configurable discount settings
- Automatic discount based on cart subtotal
- Supports percentage and fixed discounts
- Dynamic frontend messages
- Applied across cart, checkout, order, emails, and admin

## Setup Instructions
1. Install WordPress
2. Install WooCommerce
3. Copy plugin folder into /wp-content/plugins/
4. Activate plugin
5. Go to WooCommerce → Settings → Auto Discount
6. Configure settings

## Hooks Used
- woocommerce_cart_calculate_fees
- woocommerce_before_cart
- woocommerce_before_checkout_form

## Notes
- Discount applied as negative fee
- Uses sanitization and escaping