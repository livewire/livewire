/* Native snapshot traversal. Zend owns allocations and reference counts. */
#include "abi.h"
.intel_syntax noprefix
.text
.globl lw_snapshot_walk
.hidden lw_snapshot_walk
.hidden lw_snapshot_unwrap
.hidden lw_snapshot_replace
.hidden lw_snapshot_release
.type lw_snapshot_walk, @function
/* int walk(zval *slot, unsigned depth, struct context *ctx, int wrapped)
 * slot always contains an array. The top-level property map is unwrapped.
 * Return 0 on an unsupported shape, leaving slot untouched.
 */
lw_snapshot_walk:
    test esi, esi
    jz .Learly_fallback
    push rbx
    push rbp
    push r12
    push r13
    push r14
    push r15
    sub rsp, 24
    mov rbx, rdi                       /* slot to replace on success */
    mov r12d, esi                      /* remaining nesting depth */
    mov rbp, rdx                       /* shared mode, budget and metadata */
    mov dword ptr [rsp+8], ecx         /* nested array needs tuple handling */
    mov rax, qword ptr [rbx]
    test ecx, ecx
    jz .Lsource_ready
    cmp dword ptr [rbp+LW_CTX_DECODE], 0
    je .Lsource_ready
    call lw_snapshot_unwrap
    test rax, rax
    jz .Lfallback
.Lsource_ready:
    mov edx, dword ptr [rax+LW_ARRAY_USED]
    cmp edx, dword ptr [rbp+LW_CTX_BUDGET]
    ja .Lfallback
    sub dword ptr [rbp+LW_CTX_BUDGET], edx
    mov qword ptr [rsp+16], rax

    /* Reject unsupported source types before copying. Zend may unwrap references. */
    mov r14, qword ptr [rax+LW_ARRAY_DATA]
    mov ecx, LW_ZVAL_SIZE
    test byte ptr [rax+LW_ARRAY_FLAGS], LW_ARRAY_PACKED
    jnz .Lsource_stride
    mov ecx, LW_BUCKET_SIZE
.Lsource_stride:
    imul rdx, rcx
    lea r15, [r14+rdx]
.Lcheck_reference:
    cmp r14, r15
    jae .Lcopy
    movzx eax, byte ptr [r14+LW_Z_TYPE]
    cmp eax, LW_IS_ARRAY
    ja .Lfallback
    add r14, rcx
    jmp .Lcheck_reference
.Lcopy:
    mov rdi, qword ptr [rsp+16]
    call zend_array_dup@PLT
    mov r13, rax                       /* owned copy until replacement */
    mov r14, qword ptr [rax+LW_ARRAY_DATA]
    mov edx, dword ptr [rax+LW_ARRAY_USED]
    mov ecx, LW_ZVAL_SIZE
    test byte ptr [rax+LW_ARRAY_FLAGS], LW_ARRAY_PACKED
    jnz .Lcopy_stride
    mov ecx, LW_BUCKET_SIZE
.Lcopy_stride:
    mov qword ptr [rsp], rcx
    imul rdx, rcx
    lea r15, [r14+rdx]
.Lvisit:
    cmp r14, r15
    jae .Lcommit
    movzx eax, byte ptr [r14+LW_Z_TYPE]
    cmp eax, LW_IS_STRING
    jbe .Lprimitive
    cmp eax, LW_IS_ARRAY
    jne .Ldiscard
    mov rdi, r14
    lea esi, [r12-1]
    mov rdx, rbp
    mov ecx, 1
    call lw_snapshot_walk
    test eax, eax
    jz .Ldiscard
    jmp .Lnext
.Lprimitive:
    cmp eax, LW_IS_DOUBLE
    jne .Lnext
    cmp dword ptr [rbp+LW_CTX_DECODE], 0
    jne .Lnext
    /* Stock Livewire normalizes doubles equal to -0.0 to integer zero. */
    mov rax, qword ptr [r14]
    add rax, rax                       /* clear sign bit, test ±0 */
    jnz .Lnext
    mov qword ptr [r14], 0
    mov dword ptr [r14+LW_Z_TYPE], LW_IS_LONG
.Lnext:
    add r14, qword ptr [rsp]
    jmp .Lvisit
.Lcommit:
    mov rdi, rbx
    mov rsi, r13
    mov rdx, rbp
    mov ecx, dword ptr [rsp+8]
    call lw_snapshot_replace
    mov eax, 1
    jmp .Lreturn
.Ldiscard:
    mov rdi, r13
    call lw_snapshot_release
.Lfallback:
    xor eax, eax
.Lreturn:
    add rsp, 24
    pop r15
    pop r14
    pop r13
    pop r12
    pop rbp
    pop rbx
    ret
.Learly_fallback:
    xor eax, eax
    ret
.size lw_snapshot_walk, .-lw_snapshot_walk
.section .note.GNU-stack,"",@progbits
