package com.pinjaminperpus.mobile_android.ui.components

import android.content.Context
import android.view.inputmethod.InputMethodManager
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.animateColorAsState
import androidx.compose.animation.core.*
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Backspace
import androidx.compose.material.icons.filled.ContentPaste
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.alpha
import androidx.compose.ui.draw.clip
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.platform.LocalClipboardManager
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.platform.LocalSoftwareKeyboardController
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import com.pinjaminperpus.mobile_android.ui.theme.Error
import com.pinjaminperpus.mobile_android.ui.theme.Primary
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@Composable
fun OtpInputField(
    otp: String,
    onOtpChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    length: Int = 6,
    isError: Boolean = false,
    enabled: Boolean = true,
    focusRequester: FocusRequester = remember { FocusRequester() },
    onComplete: ((String) -> Unit)? = null
) {
    val context = LocalContext.current
    val view = LocalView.current
    val focusManager = LocalFocusManager.current
    val keyboardController = LocalSoftwareKeyboardController.current
    val clipboardManager = LocalClipboardManager.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val coroutineScope = rememberCoroutineScope()

    var isFocused by remember { mutableStateOf(false) }

    // Synchronize TextFieldValue with selection at end to support clean IME typing & backspace
    var textFieldValue by remember(otp) {
        mutableStateOf(
            TextFieldValue(
                text = otp,
                selection = TextRange(otp.length)
            )
        )
    }

    // Force keyboard appearance at both Compose and Android OS level
    val requestFocusAndShowKeyboard: () -> Unit = {
        coroutineScope.launch {
            // Clearing focus first forces Compose to recognize a new focus transition
            focusManager.clearFocus()
            delay(50L)
            focusRequester.requestFocus()
            keyboardController?.show()

            // OS-level fallback via InputMethodManager ensures soft keyboard pops up
            val imm = context.getSystemService(Context.INPUT_METHOD_SERVICE) as? InputMethodManager
            imm?.showSoftInput(view, InputMethodManager.SHOW_IMPLICIT)
        }
    }

    // Clipboard detection for OTP code candidate
    var clipboardOtp by remember { mutableStateOf<String?>(null) }
    val checkClipboard = {
        val clipText = clipboardManager.getText()?.text?.trim()
        if (clipText != null && clipText.length == length && clipText.all { it.isDigit() }) {
            clipboardOtp = clipText
        } else {
            clipboardOtp = null
        }
    }

    // Auto-focus and summon keyboard on initial launch
    LaunchedEffect(Unit) {
        delay(200L)
        requestFocusAndShowKeyboard()
        checkClipboard()
    }

    // App Resume Lifecycle: when user returns from email/notification, re-check clipboard & re-arm keyboard
    DisposableEffect(lifecycleOwner) {
        val observer = LifecycleEventObserver { _, event ->
            if (event == Lifecycle.Event.ON_RESUME) {
                checkClipboard()
                if (otp.length < length) {
                    coroutineScope.launch {
                        delay(150L)
                        requestFocusAndShowKeyboard()
                    }
                }
            }
        }
        lifecycleOwner.lifecycle.addObserver(observer)
        onDispose {
            lifecycleOwner.lifecycle.removeObserver(observer)
        }
    }

    // Blinking cursor animation for current active cell
    val infiniteTransition = rememberInfiniteTransition(label = "cursor_blink")
    val cursorAlpha by infiniteTransition.animateFloat(
        initialValue = 1f,
        targetValue = 0f,
        animationSpec = infiniteRepeatable(
            animation = tween(durationMillis = 500, easing = LinearEasing),
            repeatMode = RepeatMode.Reverse
        ),
        label = "cursor_alpha"
    )

    Column(
        modifier = modifier.fillMaxWidth(),
        horizontalAlignment = Alignment.CenterHorizontally
    ) {
        // Tappable container that guarantees keyboard popup
        Box(
            modifier = Modifier
                .fillMaxWidth()
                .clickable(
                    interactionSource = remember { MutableInteractionSource() },
                    indication = null,
                    enabled = enabled
                ) {
                    requestFocusAndShowKeyboard()
                },
            contentAlignment = Alignment.Center
        ) {
            BasicTextField(
                value = textFieldValue,
                onValueChange = { newValue ->
                    val filtered = newValue.text.filter { it.isDigit() }.take(length)
                    textFieldValue = newValue.copy(text = filtered, selection = TextRange(filtered.length))
                    onOtpChange(filtered)
                    if (filtered.length == length) {
                        keyboardController?.hide()
                        onComplete?.invoke(filtered)
                    }
                },
                modifier = Modifier
                    .fillMaxWidth()
                    .focusRequester(focusRequester)
                    .onFocusChanged { isFocused = it.isFocused },
                keyboardOptions = KeyboardOptions(
                    keyboardType = KeyboardType.NumberPassword,
                    imeAction = ImeAction.Done
                ),
                keyboardActions = KeyboardActions(
                    onDone = {
                        if (otp.length == length) {
                            keyboardController?.hide()
                            onComplete?.invoke(otp)
                        }
                    }
                ),
                cursorBrush = SolidColor(Color.Transparent),
                enabled = enabled,
                decorationBox = { innerTextField ->
                    // Keep Compose text input session alive in view hierarchy
                    Box(
                        modifier = Modifier
                            .size(1.dp)
                            .alpha(0.01f)
                    ) {
                        innerTextField()
                    }

                    // Visual cells row
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.spacedBy(8.dp),
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        for (index in 0 until length) {
                            val digit = otp.getOrNull(index)?.toString() ?: ""
                            val isCurrentSlot = isFocused && (index == otp.length || (index == length - 1 && otp.length == length))

                            val borderColor by animateColorAsState(
                                targetValue = when {
                                    isError -> Error
                                    isCurrentSlot -> Primary
                                    digit.isNotEmpty() -> Primary.copy(alpha = 0.5f)
                                    else -> MaterialTheme.colorScheme.outline.copy(alpha = 0.4f)
                                },
                                label = "cell_border_color"
                            )

                            val backgroundColor by animateColorAsState(
                                targetValue = when {
                                    isError -> Error.copy(alpha = 0.05f)
                                    isCurrentSlot -> Primary.copy(alpha = 0.06f)
                                    digit.isNotEmpty() -> MaterialTheme.colorScheme.surfaceVariant.copy(alpha = 0.4f)
                                    else -> MaterialTheme.colorScheme.surface
                                },
                                label = "cell_bg_color"
                            )

                            Box(
                                modifier = Modifier
                                    .weight(1f)
                                    .height(58.dp)
                                    .clip(RoundedCornerShape(12.dp))
                                    .background(backgroundColor)
                                    .border(
                                        width = if (isCurrentSlot || isError) 2.dp else 1.dp,
                                        color = borderColor,
                                        shape = RoundedCornerShape(12.dp)
                                    )
                                    .clickable(
                                        interactionSource = remember { MutableInteractionSource() },
                                        indication = null,
                                        enabled = enabled
                                    ) {
                                        requestFocusAndShowKeyboard()
                                    },
                                contentAlignment = Alignment.Center
                            ) {
                                if (digit.isNotEmpty()) {
                                    Text(
                                        text = digit,
                                        style = MaterialTheme.typography.titleLarge.copy(fontSize = 22.sp),
                                        fontWeight = FontWeight.Bold,
                                        color = if (isError) Error else MaterialTheme.colorScheme.onSurface
                                    )
                                } else if (isCurrentSlot && isFocused) {
                                    // Blinking cursor indicator
                                    Box(
                                        modifier = Modifier
                                            .width(2.dp)
                                            .height(24.dp)
                                            .alpha(cursorAlpha)
                                            .background(Primary, RoundedCornerShape(1.dp))
                                    )
                                } else {
                                    // Subtle dot placeholder
                                    Box(
                                        modifier = Modifier
                                            .size(6.dp)
                                            .alpha(0.35f)
                                            .background(
                                                MaterialTheme.colorScheme.onSurfaceVariant,
                                                CircleShape
                                            )
                                    )
                                }
                            }
                        }
                    }
                }
            )
        }

        Spacer(modifier = Modifier.height(12.dp))

        // Helper action bar: Paste from Clipboard & Clear
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            // Paste chip - automatically displays candidate code from email copy
            if (clipboardOtp != null && clipboardOtp != otp) {
                Surface(
                    modifier = Modifier.clickable {
                        clipboardOtp?.let { code ->
                            onOtpChange(code)
                            textFieldValue = TextFieldValue(text = code, selection = TextRange(code.length))
                            if (code.length == length) {
                                keyboardController?.hide()
                                onComplete?.invoke(code)
                            }
                        }
                    },
                    shape = RoundedCornerShape(8.dp),
                    color = Primary.copy(alpha = 0.12f)
                ) {
                    Row(
                        modifier = Modifier.padding(horizontal = 10.dp, vertical = 6.dp),
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(6.dp)
                    ) {
                        Icon(
                            imageVector = Icons.Default.ContentPaste,
                            contentDescription = null,
                            modifier = Modifier.size(16.dp),
                            tint = Primary
                        )
                        Text(
                            text = "Tempel dari Email: $clipboardOtp",
                            style = MaterialTheme.typography.labelMedium,
                            fontWeight = FontWeight.Bold,
                            color = Primary
                        )
                    }
                }
            } else {
                Spacer(modifier = Modifier.weight(1f))
            }

            // Clear button
            AnimatedVisibility(
                visible = otp.isNotEmpty(),
                enter = fadeIn(),
                exit = fadeOut()
            ) {
                TextButton(
                    onClick = {
                        onOtpChange("")
                        textFieldValue = TextFieldValue("", TextRange.Zero)
                        requestFocusAndShowKeyboard()
                    },
                    contentPadding = PaddingValues(horizontal = 8.dp, vertical = 4.dp)
                ) {
                    Icon(
                        imageVector = Icons.AutoMirrored.Filled.Backspace,
                        contentDescription = "Hapus",
                        modifier = Modifier.size(16.dp),
                        tint = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                    Spacer(modifier = Modifier.width(4.dp))
                    Text(
                        text = "Hapus",
                        style = MaterialTheme.typography.labelMedium,
                        color = MaterialTheme.colorScheme.onSurfaceVariant
                    )
                }
            }
        }
    }
}
