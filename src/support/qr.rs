use qrcode::QrCode;
use qrcode::types::Color;

/// Renders `text` as an SVG QR code (black modules on white), like the PHP QrCode helper.
pub fn svg(text: &str, scale: usize, quiet: usize) -> laravel::Result<String> {
    let code =
        QrCode::new(text.as_bytes()).map_err(|error| laravel::Error::msg(format!("QR encode failed: {error}")))?;
    let width = code.width();
    let colors: Vec<Color> = code.to_colors();
    let scale = scale.max(1);
    let size = (width + quiet * 2) * scale;

    let mut svg = format!(
        "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 {size} {size}\" width=\"{size}\" height=\"{size}\" shape-rendering=\"crispEdges\"><rect width=\"100%\" height=\"100%\" fill=\"#fff\"/><path fill=\"#000\" d=\"",
    );

    for row in 0..width {
        let mut column = 0;

        while column < width {
            if colors[row * width + column] != Color::Dark {
                column += 1;
                continue;
            }

            let start = column;

            while column < width && colors[row * width + column] == Color::Dark {
                column += 1;
            }

            let x = (start + quiet) * scale;
            let y = (row + quiet) * scale;
            let run = (column - start) * scale;

            svg.push_str(&format!("M{x} {y}h{run}v{scale}h-{run}z"));
        }
    }

    svg.push_str("\"/></svg>");

    Ok(svg)
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn renders_a_square_svg() {
        let svg = svg("http://localhost:8080/order/abc", 4, 2).unwrap();

        assert!(svg.starts_with("<svg"));
        assert!(svg.ends_with("</svg>"));
        assert!(svg.contains("<path fill=\"#000\" d=\"M"));
    }
}
